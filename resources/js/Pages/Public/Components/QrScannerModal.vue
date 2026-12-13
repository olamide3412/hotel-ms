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
            statusText.value = 'Camera active (browser auto-scan unsupported — type code below).';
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
    <div class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/80 backdrop-blur-sm">
        <div class="bg-[#13111c] text-[#ecebf6] border border-white/10 rounded-3xl shadow-2xl max-w-md w-full p-5 space-y-4">
            <div class="flex items-center justify-between pb-2 border-b border-white/10">
                <h3 class="text-sm font-black flex items-center gap-2">
                    <i class="fa-solid fa-qrcode text-[#d10e1e]"></i>
                    <span>Scan QR / Barcode</span>
                </h3>
                <button type="button" @click="emit('close')" class="w-8 h-8 rounded-full bg-white/5 hover:bg-white/15 flex items-center justify-center">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>

            <div class="relative rounded-2xl overflow-hidden bg-black h-56 flex items-center justify-center">
                <video ref="videoRef" playsinline muted class="w-full h-full object-cover"></video>
                <div class="absolute inset-6 border-2 border-[#d10e1e]/70 rounded-xl pointer-events-none"></div>
            </div>

            <p class="text-[11px] text-center opacity-70">{{ statusText }}</p>

            <form @submit.prevent="submitManual" class="flex gap-2 text-xs">
                <input v-model="manualCode" type="text" placeholder="Or enter item / QR code..." class="flex-1 px-3 py-2 rounded-xl bg-[#1a1726] border border-white/10 text-white" />
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#b3000f] text-white font-bold">Go</button>
            </form>
        </div>
    </div>
</template>

