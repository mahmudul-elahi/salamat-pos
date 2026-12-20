<script setup>
import { ref, onBeforeUnmount } from "vue";
import { Camera, VideoCameraOff, RefreshDouble } from "@iconoir/vue";

const props = defineProps({
    modelValue: { type: [Blob, null], default: null },
});

const emit = defineEmits(["update:modelValue"]);

const videoEl        = ref(null);
const stream         = ref(null);
const previewUrl     = ref(null);
const cameraError    = ref(null);
const starting       = ref(false);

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

    const canvas = document.createElement("canvas");
    canvas.width  = videoEl.value.videoWidth;
    canvas.height = videoEl.value.videoHeight;
    canvas.getContext("2d").drawImage(videoEl.value, 0, 0, canvas.width, canvas.height);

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

            <template v-if="!cameraError">
                <button v-if="!previewUrl" type="button" class="selfie-capture__action"
                    :disabled="starting" @click="capture">
                    <Camera width="16" height="16" /> {{ $t('take_selfie') }}
                </button>
                <button v-else type="button" class="selfie-capture__action" @click="retake">
                    <RefreshDouble width="16" height="16" /> {{ $t('retake_selfie') }}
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

    /* Capture / retake button floating over the bottom of the picture */
    &__action {
        position: absolute;
        left: 50%;
        bottom: 10px;
        transform: translateX(-50%);
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 32px;
        padding: 0 12px;
        border: none;
        border-radius: 6px;
        background: rgba(17, 24, 39, 0.62);
        backdrop-filter: blur(6px);
        color: #fff;
        font-size: 12.5px;
        font-weight: 600;
        white-space: nowrap;
        cursor: pointer;
        transition: background-color 0.2s ease;

        &:hover { background: rgba(17, 24, 39, 0.8); }
        &:disabled { opacity: 0.6; cursor: default; }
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
</style>
