<script setup>
import appI18n from '@/i18n';
import { ref, onMounted, inject } from 'vue';
import { POLICY_SETTINGS, POLICY_SETTINGS_UPDATE } from "@/services/endpoints/landlord.js";
import Axios from "@/services/axios/index.js";
import { useToast } from "vue-toastification";

// Inject tenantId
const tenantId = inject('tenantId');

// Loader
const pageLoader = ref(false);
const loadError = ref("");
const toast = useToast();
// Form data for the editor
const formData = ref({
    value: "",
    id: null
});

// Errors
const errors = ref({});

// Fetch policies (for terms-condition)
const fetchPolicies = () => {
    pageLoader.value = true;

    const url = tenantId
        ? `${POLICY_SETTINGS}?type=terms-condition&tenant_id=${tenantId}`
        : `${POLICY_SETTINGS}?type=terms-condition`;

    Axios.get(url)
        .then(({ data }) => {
            if (data.result.length) {
                const policy = data.result[0];
                formData.value.id = policy.id;
                formData.value.value = policy.value;
            } else {
                formData.value.id = null;
                formData.value.value = "";
            }
        })
        .catch((err) => {
            loadError.value = err.response?.data?.message || appI18n.global.t('failed_to_load_policy');
        })
        .finally(() => (pageLoader.value = false));
};

// Submit update for terms-condition
const submit = () => {
    pageLoader.value = true;

    const payload = {
        value: formData.value.value,
        type: "terms-condition",
        tenant_id: tenantId
    };

    let url = formData.value.id 
        ? `${POLICY_SETTINGS_UPDATE}/${formData.value.id}` 
        : `${POLICY_SETTINGS_UPDATE}`; 
        
    Axios.post(url, payload)
        .then(({ data }) => {
            if (!formData.value.id && data.result?.id) {
                 formData.value.id = data.result.id;
            }
            toast.success(appI18n.global.t('policy_updated_successfully'));
        })
        .catch(err => {
            errors.value = err.response?.data?.errors || {};
        })
        .finally(() => (pageLoader.value = false));
};

onMounted(() => {
    fetchPolicies();
});
</script>

<template>
    <div class="policy-section">
        <app-loader v-if="pageLoader" />

        <div v-else-if="loadError" class="alert alert-danger" role="alert">
            {{ loadError }}
        </div>

        <form v-else @submit.prevent="submit">
            <div class="mb-4">
                <app-input
                    type="tiptap"
                    id="value"
                    :label="$t('value')"
                    label-required
                    v-model="formData.value"
                    :errors="$errors(errors, 'value')" />
            </div>

            <button class="btn btn-primary mt-3">
                {{ $t("update") }}
            </button>
        </form>
    </div>
</template>

<style scoped lang="scss">
/* Add styling as needed */
</style>
