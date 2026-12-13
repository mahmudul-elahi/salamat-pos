import {computed, onBeforeUnmount, ref} from "vue";

// Without one of these, Chrome records a voice note as a video and Messenger refuses it.
const AUDIO_TYPES = ["audio/mp4", "audio/webm;codecs=opus", "audio/webm"];

export function useVoiceRecorder() {
    const isRecording = ref(false);
    const seconds = ref(0);
    const duration = computed(
        () => `${String(Math.floor(seconds.value / 60)).padStart(2, "0")}:${String(seconds.value % 60).padStart(2, "0")}`
    );

    let recorder = null;
    let stream = null;
    let timer = null;

    function release() {
        clearInterval(timer);
        stream?.getTracks().forEach((track) => track.stop());
        stream = null;
        recorder = null;
        isRecording.value = false;
    }

    async function start() {
        stream = await navigator.mediaDevices.getUserMedia({audio: true});
        const mimeType = AUDIO_TYPES.find((type) => MediaRecorder.isTypeSupported(type));
        recorder = new MediaRecorder(stream, mimeType ? {mimeType} : undefined);
        recorder.start();
        seconds.value = 0;
        isRecording.value = true;
        timer = setInterval(() => seconds.value++, 1000);
    }

    /** Ends the recording and returns it as a file. */
    function stop() {
        return new Promise((resolve) => {
            const type = recorder.mimeType || "audio/webm";
            const chunks = [];
            recorder.ondataavailable = ({data}) => data.size && chunks.push(data);
            recorder.onstop = () => {
                const extension = type.includes("mp4") ? "m4a" : "weba";
                resolve(new File(chunks, `voice-note-${Date.now()}.${extension}`, {type}));
                release();
            };
            recorder.stop();
        });
    }

    onBeforeUnmount(release);

    return {isRecording, duration, start, stop, cancel: release};
}
