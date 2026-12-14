<script setup>
import { ref, onMounted, onUnmounted } from 'vue';

const emit = defineEmits(['close', 'scanned']);

const videoRef = ref(null);
const manualCode = ref('');
const statusText = ref('Starting camera...');
let stream = null;
let rafId = null;

onMounted(async () => {
    if (!navigator.mediaDevices?.getUserMedia) {
        statusText.value = 'Camera not available on this device. Enter a menu code or search term below.';
        return;
    }

    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        if (videoRef.value) {
            videoRef.value.srcObject = stream;
            await videoRef.value.play();
        }

        if ('BarcodeDetector' in window) {
            statusText.value = 'Point camera at a QR code or barcode...';
            const detector = new window.BarcodeDetector({ formats: ['qr_code', 'ean_13', 'code_128'] });
            const scanLoop = async () => {
                if (!videoRef.value) return;
                try {
                    const codes = await detector.detect(videoRef.value);
                    if (codes.length > 0 && codes[0].rawValue) {
                        emit('scanned', codes[0].rawValue);
                        return;
                    }
                } catch {
                    // ignore transient frame error
                }
                rafId = requestAnimationFrame(scanLoop);
            };
            rafId = requestAnimationFrame(scanLoop);
        } else {
            statusText.value = 'Camera active (browser auto-scan unsupported â€” type code below).';
        }
    } catch {
        statusText.value = 'Camera permission denied. Enter a code or search term below.';
    }
});

onUnmounted(() => {
    if (rafId) cancelAnimationFrame(rafId);
    if (stream) stream.getTracks().forEach(t => t.stop());
});

const submitManual = () => {
    if (!manualCode.value.trim()) return;
    emit('scanned', manualCode.value.trim());
};
</script>

<template>
    <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60 dark:bg-black/80 backdrop-blur-sm">
        <div class="bg-white dark:bg-[#13111c] text-slate-900 dark:text-[#ecebf6] border border-slate-200 dark:border-white/10 rounded-3xl shadow-2xl max-w-md w-full p-5 space-y-4">
            <div class="flex items-center justify-between pb-2 border-b border-slate-200 dark:border-white/10">
                <h3 class="text-sm font-black flex items-center gap-2 text-slate-900 dark:text-white">
                    <i class="fa-solid fa-qrcode text-primary"></i>
                    <span>Scan QR / Barcode</span>
                </h3>
                <button type="button" @click="emit('close')" class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 dark:bg-white/5 dark:hover:bg-white/15 text-slate-600 dark:text-white flex items-center justify-center cursor-pointer">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="relative rounded-2xl overflow-hidden bg-black h-56 flex items-center justify-center">
                <video ref="videoRef" playsinline muted class="w-full h-full object-cover"></video>
                <div class="absolute inset-6 border-2 border-primary/70 rounded-xl pointer-events-none"></div>
            </div>

            <p class="text-[11px] text-center text-slate-500 dark:opacity-70">{{ statusText }}</p>

            <form @submit.prevent="submitManual" class="flex gap-2 text-xs">
                <input v-model="manualCode" type="text" placeholder="Or enter item / QR code..." class="flex-1 px-3 py-2 rounded-xl bg-slate-50 dark:bg-[#1a1726] border border-slate-300 dark:border-white/10 text-slate-900 dark:text-white placeholder:text-slate-400" />
                <button type="submit" class="px-4 py-2 rounded-xl bg-primary text-white font-bold cursor-pointer">Go</button>
            </form>
        </div>
    </div>
</template>

