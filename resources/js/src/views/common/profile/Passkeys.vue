<script setup>
import {onMounted, ref} from "vue";
import {useToast} from "vue-toastification";
import {browserSupportsWebAuthn, startRegistration} from "@simplewebauthn/browser";
import Axios from "@/services/axios/index.js";
import {PASSKEYS, PASSKEY_REGISTER_OPTIONS} from "@/services/endpoints/app.js";
import {useTimezone} from "@/utils/useTimezone.js";
import {FingerprintCircle, Plus, Trash, EditPencil} from "@iconoir/vue";

const toast = useToast();
const {formatDateTime} = useTimezone();

const supported = browserSupportsWebAuthn();
const passkeys = ref([]);
const loading = ref(true);
const adding = ref(false);
const showForm = ref(false);
const formData = ref({});
const errors = ref({});

// A sensible default name, e.g. "Chrome on Android"; the user can change it.
const guessDeviceName = () => {
    const ua = navigator.userAgent;
    const os = /Android/i.test(ua) ? "Android"
        : /iPhone|iPad/i.test(ua) ? "iPhone/iPad"
        : /Mac OS X/i.test(ua) ? "Mac"
        : /Windows/i.test(ua) ? "Windows"
        : /Linux/i.test(ua) ? "Linux" : "this device";
    const browser = /Edg\//.test(ua) ? "Edge"
        : /Firefox\//.test(ua) ? "Firefox"
        : /Chrome\//.test(ua) ? "Chrome"
        : /Safari\//.test(ua) ? "Safari" : "Browser";
    return `${browser} on ${os}`;
};

const load = async () => {
    loading.value = true;
    try {
        const {data} = await Axios.get(PASSKEYS);
        passkeys.value = data.result ?? [];
    } catch (error) {
        toast.error(error?.response?.data?.message ?? "Could not load your passkeys.");
    } finally {
        loading.value = false;
    }
};

const openForm = () => {
    formData.value = {name: guessDeviceName(), current_password: ""};
    errors.value = {};
    showForm.value = true;
};

const addPasskey = async () => {
    adding.value = true;
    errors.value = {};

    try {
        const {data: options} = await Axios.post(PASSKEY_REGISTER_OPTIONS, {
            current_password: formData.value.current_password,
        });

        let credential;
        try {
            credential = await startRegistration({optionsJSON: options.result});
        } catch (error) {
            if (error?.name === "InvalidStateError") {
                toast.error("This device already has a passkey for your account.");
            } else if (error?.name !== "NotAllowedError" && error?.name !== "AbortError") {
                toast.error("This device could not create a passkey.");
            }
            return;
        }

        const {data} = await Axios.post(PASSKEYS, {
            name: formData.value.name,
            passkey: JSON.stringify(credential),
        });
        toast.success(data.message);
        showForm.value = false;
        await load();
    } catch (error) {
        const response = error?.response;
        if (response?.status === 422) {
            errors.value = response.data.errors;
        } else if (response?.data?.message) {
            toast.error(response.data.message);
        }
    } finally {
        adding.value = false;
    }
};

const rename = async (passkey) => {
    const name = window.prompt("New name for this passkey", passkey.name);
    if (!name || name.trim() === passkey.name) return;

    try {
        const {data} = await Axios.patch(`${PASSKEYS}/${passkey.id}`, {name: name.trim()});
        toast.success(data.message);
        await load();
    } catch (error) {
        toast.error(error?.response?.data?.message ?? "Could not rename the passkey.");
    }
};

const remove = async (passkey) => {
    if (!window.confirm(`Remove the passkey "${passkey.name}"? You won't be able to sign in with it any more.`)) return;

    try {
        const {data} = await Axios.delete(`${PASSKEYS}/${passkey.id}`);
        toast.success(data.message);
        await load();
    } catch (error) {
        toast.error(error?.response?.data?.message ?? "Could not remove the passkey.");
    }
};

onMounted(load);
</script>

<template>
    <div>
        <p class="text-muted mb-4">
            A passkey lets you sign in with your fingerprint, face, screen lock or security key instead of
            your password. Add one on each device you use. Your password keeps working as well.
        </p>

        <div v-if="loading" class="py-3">
            <app-button-loader/>
        </div>

        <template v-else>
            <p v-if="!passkeys.length" class="mb-4">You haven't added a passkey yet.</p>

            <ul v-else class="list-group mb-4">
                <li v-for="passkey in passkeys" :key="passkey.id"
                    class="list-group-item d-flex align-items-center justify-content-between gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <FingerprintCircle width="24" height="24"/>
                        <div>
                            <div class="fw-semibold">{{ passkey.name }}</div>
                            <small class="text-muted">
                                Added {{ formatDateTime(passkey.created_at) }}
                                · Last used {{ passkey.last_used_at ? formatDateTime(passkey.last_used_at) : "never" }}
                            </small>
                        </div>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" title="Rename"
                                @click="rename(passkey)">
                            <EditPencil width="16" height="16"/>
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" title="Remove"
                                @click="remove(passkey)">
                            <Trash width="16" height="16"/>
                        </button>
                    </div>
                </li>
            </ul>
        </template>

        <p v-if="!supported" class="text-muted">
            This browser or device doesn't support passkeys. Open your profile on a phone or a computer with
            a fingerprint reader, face unlock or Windows Hello to add one.
        </p>

        <template v-else>
            <button v-if="!showForm" type="button" class="btn btn-primary shadow" @click="openForm">
                <Plus/>
                Add a passkey
            </button>

            <form v-else @submit.prevent="addPasskey" style="max-width: 480px">
                <div class="mb-4">
                    <app-input id="passkey_name"
                               type="text"
                               label="Passkey name"
                               label-required
                               placeholder="e.g. My phone"
                               v-model="formData.name"
                               :errors="$errors(errors, 'name')"/>
                </div>
                <div class="mb-4">
                    <app-input id="passkey_current_password"
                               type="password"
                               :label="$t('current_password')"
                               label-required
                               :placeholder="$t('current_password')"
                               v-model="formData.current_password"
                               :errors="$errors(errors, 'current_password')"/>
                </div>
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary shadow" :disabled="adding">
                        <app-button-loader v-if="adding"/>
                        Continue
                    </button>
                    <button type="button" class="btn btn-outline-secondary" :disabled="adding"
                            @click="showForm = false">
                        Cancel
                    </button>
                </div>
            </form>
        </template>
    </div>
</template>

<style scoped lang="scss"></style>
