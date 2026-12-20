<script setup>
import appI18n from '@/i18n';
import {ref} from "vue";
import AuthLayout from "@/views/common/auth/layout/AuthLayout.vue";
import {LOGIN_API, PASSKEY_LOGIN, PASSKEY_LOGIN_OPTIONS} from "@/services/endpoints/app.js";
import {browserSupportsWebAuthn, startAuthentication} from "@simplewebauthn/browser";
import Axios from "@/services/axios/index.js";
import {useToast} from "vue-toastification";
import {setToken} from "@/utils/token.js";
import {urlGenerator} from "@/utils/urlGenerator.js";
import {setTenant} from "@/utils/tenant.js";
import router from "@/router/index.js";
import {FingerprintCircle} from "@iconoir/vue";

const toast = useToast();

const formData = ref({});
const preloader = ref(false);
const errors = ref({});

// Shown only on browsers/devices that can use passkeys.
const passkeySupported = browserSupportsWebAuthn();
const passkeyPreloader = ref(false);

// Same for password and passkey login: store the token and open the dashboard.
const completeLogin = (data) => {
    setToken(data.result.access_token);
    toast.success(data.message);
    const tenant = data.result.user['tenant'];
    if (tenant) {
        setTenant(tenant);
    }
    window.location.replace(urlGenerator('dashboard'))
};

// Handle form submission
const handleSubmit = async () => {
    preloader.value = true;
    errors.value = {};

    try {
        const {data} = await Axios.post(LOGIN_API, formData.value);
        completeLogin(data);

    } catch ({response}) {
        if (response.status === 422) {
            errors.value = response.data.errors;
        } else {
            toast.error(response.data.message);
        }
    } finally {
        preloader.value = false;
    }
};

const handlePasskeyLogin = async () => {
    passkeyPreloader.value = true;

    try {
        const {data: challenge} = await Axios.post(PASSKEY_LOGIN_OPTIONS);

        let credential;
        try {
            credential = await startAuthentication({optionsJSON: challenge.result.options});
        } catch (error) {
            // The user closed the passkey prompt or it timed out: nothing to report.
            if (error?.name !== 'NotAllowedError' && error?.name !== 'AbortError') {
                toast.error(appI18n.global.t('this_device_could_not_use_a_passkey_sign_in_with_your_passwo'));
            }
            return;
        }

        const {data} = await Axios.post(PASSKEY_LOGIN, {
            key: challenge.result.key,
            passkey: JSON.stringify(credential),
        });
        completeLogin(data);
    } catch (error) {
        const message = error?.response?.data?.message;
        if (message) {
            toast.error(message);
        }
    } finally {
        passkeyPreloader.value = false;
    }
};
</script>

<template>
    <auth-layout>
        <template v-slot:auth-content>
            <form ref="form" @submit.prevent="handleSubmit">
                <div class="mb-4">
                    <app-input
                        type="email"
                        id="email"
                        :label="$t('email')"
                        :label-required="true"
                        :placeholder="$t('email')"
                        v-model="formData.email"
                        :errors="$errors(errors, 'email')"/>
                </div>
                <div class="mb-4 position-relative">
                    <app-input
                        type="password"
                        id="password"
                        :label="$t('password')"
                        :placeholder="$t('password')"
                        :label-required="true"
                        v-model="formData.password"
                        :errors="$errors(errors, 'password')"/>
                    <div class="d-flex justify-content-between">
                        <router-link
                            class="brand-color text-end d-block mt-2"
                            to="/forgot-password">{{ $t('forget_password') }}

                        </router-link>

                        <router-link
                            class="d-flex justify-content-end mt-2 brand-color"
                            to="/register">{{ $t("sign_up") }}
                        </router-link>
                    </div>


                </div>

                <button
                    type="submit"
                    class="btn btn-primary w-100 shadow rounded-3 mb-3"
                    :disabled="preloader">
                    <app-button-loader v-if="preloader"/>
                    {{ $t('sign_in') }}
                </button>

                <template v-if="passkeySupported">
                    <div class="passkey-divider mb-3">
                        <span>or</span>
                    </div>

                    <button
                        type="button"
                        class="btn btn-primary-outline passkey-btn w-100 rounded-3 mb-3 d-flex align-items-center justify-content-center gap-2"
                        :disabled="passkeyPreloader || preloader"
                        @click="handlePasskeyLogin">
                        <app-button-loader v-if="passkeyPreloader"/>
                        <FingerprintCircle v-else/>
                        {{ $t('sign_in_with_passkey') }}
                    </button>
                </template>
            </form>
        </template>
    </auth-layout>
</template>

<style scoped lang="scss">
.passkey-divider {
    display: flex;
    align-items: center;
    gap: 12px;
    color: var(--primary-paragraph, #6c757d);
    font-size: 0.8rem;
    text-transform: uppercase;
    letter-spacing: 0.5px;

    &::before,
    &::after {
        content: "";
        flex: 1;
        height: 1px;
        background-color: var(--border-color, #e5e7eb);
    }
}

.passkey-btn {
    background-color: transparent;

    &:disabled {
        opacity: 0.65;
    }
}
</style>
