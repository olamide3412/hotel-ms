export const MAX_IMAGE_BYTES = 2 * 1024 * 1024; // 2 MB strict limit
export const TARGET_OPTIMIZED_BYTES = 1.85 * 1024 * 1024; // Safe headroom under 2 MB

export function formatBytes(bytes) {
    if (!bytes || bytes <= 0) return '0 B';
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

/**
 * Client-side canvas image optimizer (WebP with JPEG fallback).
 * Shrinks large phone/camera photos so they are always well below 2 MB before uploading.
 */
export function optimizeImageFile(file, { maxDimension = 1200, quality = 0.82 } = {}) {
    return new Promise((resolve, reject) => {
        if (!file || !(file instanceof File)) {
            resolve(file);
            return;
        }

        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (ext === 'heic' || ext === 'heif' || file.type === 'image/heic' || file.type === 'image/heif') {
            reject(new Error(`"${file.name}" is in HEIC format which is not supported. Please convert it to JPG, PNG, or WebP first.`));
            return;
        }

        if (file.type === 'image/svg+xml' || file.type === 'image/gif') {
            resolve(file);
            return;
        }

        const objectUrl = URL.createObjectURL(file);
        const img = new Image();

        img.onload = () => {
            try {
                let { width, height } = img;
                if (width > maxDimension || height > maxDimension) {
                    const ratio = Math.min(maxDimension / width, maxDimension / height);
                    width = Math.max(1, Math.round(width * ratio));
                    height = Math.max(1, Math.round(height * ratio));
                }

                const canvas = document.createElement('canvas');
                canvas.width = width;
                canvas.height = height;
                const ctx = canvas.getContext('2d');
                if (!ctx) {
                    URL.revokeObjectURL(objectUrl);
                    resolve(file);
                    return;
                }

                ctx.drawImage(img, 0, 0, width, height);
                const baseName = file.name.replace(/\.[^.]+$/, '') || 'room-photo';

                const encodeWithQuality = (q, mime, extension) =>
                    new Promise((res) => {
                        canvas.toBlob(
                            (blob) => {
                                if (blob && blob.size > 0) {
                                    res(new File([blob], `${baseName}.${extension}`, { type: blob.type || mime, lastModified: Date.now() }));
                                } else {
                                    res(null);
                                }
                            },
                            mime,
                            q
                        );
                    });

                (async () => {
                    let candidate = await encodeWithQuality(quality, 'image/webp', 'webp');
                    let mime = 'image/webp';
                    let extension = 'webp';

                    if (!candidate || candidate.type !== 'image/webp') {
                        mime = 'image/jpeg';
                        extension = 'jpg';
                        candidate = await encodeWithQuality(quality, mime, extension);
                    }

                    // Step down quality if still above 1.85 MB so it always fits under the 2 MB limit
                    let q = quality;
                    while (candidate && candidate.size > TARGET_OPTIMIZED_BYTES && q > 0.4) {
                        q = Math.max(0.4, Number((q - 0.12).toFixed(2)));
                        candidate = await encodeWithQuality(q, mime, extension);
                    }

                    URL.revokeObjectURL(objectUrl);

                    if (!candidate) {
                        resolve(file);
                        return;
                    }

                    // Keep original only if it was already tiny and smaller than the encoded output
                    if (candidate.size >= file.size && file.size <= 300 * 1024 && ['image/webp', 'image/jpeg', 'image/png'].includes(file.type)) {
                        resolve(file);
                        return;
                    }

                    resolve(candidate);
                })();
            } catch (err) {
                URL.revokeObjectURL(objectUrl);
                resolve(file);
            }
        };

        img.onerror = () => {
            URL.revokeObjectURL(objectUrl);
            reject(new Error(`Could not read "${file.name}". Please upload a valid JPG, PNG, or WebP image.`));
        };

        img.src = objectUrl;
    });
}
