<script setup>
import { ref, onBeforeUnmount } from "vue";
import { VideoCameraOff, RefreshDouble } from "@iconoir/vue";

const props = defineProps({
    modelValue: { type: [Blob, null], default: null },
});

const emit = defineEmits(["update:modelValue"]);

const videoEl        = ref(null);
const stream         = ref(null);
const previewUrl     = ref(null);
const cameraError    = ref(null);
const starting       = ref(false);
const flash          = ref(false);

const stopStream = () => {
    stream.value?.getTracks().forEach((track) => track.stop());
    stream.value = null;
};

const startCamera = async () => {
    cameraError.value = null;
    starting.value = true;

    try {
        if (!window.isSecureContext) {
            throw new Error("insecure_context");
        }
        if (!navigator.mediaDevices?.getUserMedia) {
            throw new Error("unsupported");
        }

        stream.value = await navigator.mediaDevices.getUserMedia({ video: { facingMode: "user" } });
        if (videoEl.value) {
            videoEl.value.srcObject = stream.value;
        }
    } catch (err) {
        cameraError.value = err?.message === "insecure_context"
            ? "Camera requires a secure (HTTPS) connection"
            : err?.name === "NotAllowedError"
                ? "Camera permission denied"
                : err?.name === "NotFoundError"
                    ? "No camera found"
                    : err?.name === "NotReadableError"
                        ? "Camera is in use by another app"
                        : "Camera unavailable";
    } finally {
        starting.value = false;
    }
};

const capture = () => {
    if (!videoEl.value) return;

    flash.value = true;
    setTimeout(() => { flash.value = false; }, 350);

    const canvas = document.createElement("canvas");
    canvas.width  = videoEl.value.videoWidth;
    canvas.height = videoEl.value.videoHeight;
    // Save the photo mirrored, exactly as the live (mirrored) preview shows it,
    // so the picture doesn't flip when the shutter is pressed.
    const ctx = canvas.getContext("2d");
    ctx.translate(canvas.width, 0);
    ctx.scale(-1, 1);
    ctx.drawImage(videoEl.value, 0, 0, canvas.width, canvas.height);

    canvas.toBlob((blob) => {
        if (!blob) return;
        previewUrl.value = URL.createObjectURL(blob);
        emit("update:modelValue", blob);
        stopStream();
    }, "image/jpeg", 0.85);
};

const retake = () => {
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
        previewUrl.value = null;
    }
    emit("update:modelValue", null);
    startCamera();
};

onBeforeUnmount(() => {
    stopStream();
    if (previewUrl.value) {
        URL.revokeObjectURL(previewUrl.value);
    }
});

startCamera();
</script>

<template>
    <div class="selfie-capture">
        <div class="selfie-capture__frame">
            <img v-if="previewUrl" :src="previewUrl" alt="Selfie preview" class="selfie-capture__media" />
            <video v-else-if="!cameraError" ref="videoEl" autoplay muted playsinline
                class="selfie-capture__media selfie-capture__media--mirrored" />
            <div v-else class="selfie-capture__error">
                <VideoCameraOff width="28" height="28" />
                <span>{{ cameraError }}</span>
            </div>

            <div v-if="flash" class="selfie-capture__flash"></div>

            <template v-if="!cameraError">
                <!-- iPhone-style shutter -->
                <button v-if="!previewUrl" type="button" class="selfie-capture__shutter"
                    :disabled="starting" :title="$t('take_selfie')" :aria-label="$t('take_selfie')"
                    @click="capture">
                    <span></span>
                </button>
                <button v-else type="button" class="selfie-capture__retake"
                    :title="$t('retake_selfie')" :aria-label="$t('retake_selfie')" @click="retake">
                    <RefreshDouble width="18" height="18" />
                </button>
            </template>
        </div>
    </div>
</template>

<style scoped lang="scss">
.selfie-capture {
    &__frame {
        position: relative;
        width: 100%;
        aspect-ratio: 4 / 3;
        border-radius: 6px;
        overflow: hidden;
        background: #111827;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid var(--border-color);
    }

    &__media {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    &__media--mirrored {
        transform: scaleX(-1);
    }

    /* Round shutter, like the iPhone camera */
    &__shutter {
        position: absolute;
        left: 50%;
        bottom: 12px;
        transform: translateX(-50%);
        width: 56px;
        height: 56px;
        padding: 0;
        border-radius: 50%;
        border: 3px solid #fff;
        background: transparent;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.25);

        span {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            background: #fff;
            transition: transform 0.15s ease, background-color 0.15s ease;
        }

        &:hover span { background: #f1f1f1; }
        &:active span { transform: scale(0.86); }
        &:disabled { opacity: 0.5; cursor: default; }
    }

    /* Small round retake button after the photo is taken */
    &__retake {
        position: absolute;
        right: 10px;
        bottom: 10px;
        width: 40px;
        height: 40px;
        padding: 0;
        border: none;
        border-radius: 50%;
        background: rgba(17, 24, 39, 0.55);
        backdrop-filter: blur(6px);
        color: #fff;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: background-color 0.2s ease;

        &:hover { background: rgba(17, 24, 39, 0.8); }
    }

    /* Quick white flash when the photo is taken */
    &__flash {
        position: absolute;
        inset: 0;
        background: #fff;
        pointer-events: none;
        animation: selfie-flash 0.35s ease-out forwards;
    }

    &__error {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 6px;
        color: #9ca3af;
        font-size: 12px;
        text-align: center;
        padding: 8px;
    }
}

@keyframes selfie-flash {
    from { opacity: 0.85; }
    to   { opacity: 0; }
}
</style>
