<script setup>
import appI18n from '@/i18n';
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useToast } from 'vue-toastification';
import { OFFERS } from '@/services/endpoints/Ecommerce.js';
import Attachment from "@/views/global/input/uploader/Attachment.vue";
import MobileImageInput from "@/views/landlord/common/component/MobileImageInput.vue";
import OfferProductPicker from "@/views/landlord/Ecommerce/offer/Component/OfferProductPicker.vue";
import OfferProductTable from "@/views/landlord/Ecommerce/offer/Component/OfferProductTable.vue";
import { discountOf, hasInvalidSellingPrice, withSellingPrice } from "@/views/landlord/Ecommerce/offer/offerProductPrice.js";
import MediaModal from "@/views/landlord/pos/mediaModal/MediaModal.vue";
import { format } from "date-fns";
import Axios from "@/services/axios/index.js";

const router = useRouter();
const toast = useToast();

const typeOptions = [
    { id: 'campaign', name: 'Campaign' },
    { id: 'flash_sale', name: 'Flash Sale' },
    { id: 'coupon', name: 'Coupon' },
];

const mediaModalActive = ref(false);
const currentImageTarget = ref({ field: null, index: null });
const pageLoader = ref(false);

const formData = ref({
    products: [],
    title: '',
    description: '',
    type: 'flash_sale',
    start_at: null,
    end_at: null,
    banner: null,
    mobile_banner: null,
    is_active: 1,
});
const errors = ref({});

const mediaLibraryModal = (field, index = null) => {
    currentImageTarget.value = { field, index };
    mediaModalActive.value = true;
}

const handleMediaSelected = (url) => {
    if (currentImageTarget.value.field) {
        formData.value[currentImageTarget.value.field] = url;
    }
    closeMediaModalActive();
};
const closeMediaModalActive = () => {
    mediaModalActive.value = false;
    currentImageTarget.value = { field: null, index: null };
    document.body.classList.remove('modal-open');
    document.body.style.overflow = 'visible';
    document.body.style.paddingRight = '0px';
};

const addProductRows = (rows) => {
    formData.value.products.push(...rows.map(withSellingPrice));
};

const removeProductRow = (index) => {
    formData.value.products.splice(index, 1);
};

const preloader = ref(false);
const submit = () => {
    if (formData.value.products.some(hasInvalidSellingPrice)) {
        toast.error(appI18n.global.t('enter_a_selling_price_lower_than_the_base_price'));
        return;
    }

    preloader.value = true;
    Axios.post(OFFERS, {
        ...formData.value,
        start_at: formData.value.start_at ? format(new Date(formData.value.start_at), 'yyyy-MM-dd HH:mm') : null,
        end_at: formData.value.end_at ? format(new Date(formData.value.end_at), 'yyyy-MM-dd HH:mm') : null,
        products: (formData.value.products ?? []).map((row) => ({
            ...discountOf(row),
            special_price: row.special_price ?? null,
            product_id: row.product_id,
            product_variant_id: row.product_variant_id,
        })),
    }).then(() => {
        router.push({ name: 'OfferList' });
    }).catch((err) => {
        if (err.response?.data?.errors) {
            errors.value = err.response.data.errors;
        }
    }).finally(() => {
        preloader.value = false;
    });
};

</script>

<template>
    <div class="content-wrapper">
        <app-breadcrumb :page-title="$t('add_offer')" />
        <app-loader v-if="pageLoader" />
        <div v-else class="card">
            <div class="card-body">
                <form>
                    <div class="row g-4">
                        <div class="col-md-12">
                            <app-input id="title" :label="$t('title')" label-required v-model="formData.title"
                                :placeholder="$t('enter_offer_title')" :errors="$errors(errors, 'title')" />
                        </div>
                        <div class="col-md-6">
                            <Attachment :label="$t('banner')" id="banner" v-model="formData.banner"
                                :error="$errors(errors, 'banner')" @click="mediaLibraryModal('banner')" :showInput="false"
                                :recommended-size="$t('recommended_size_is', { size: '1920 X 510 PX', ratio: '3.76:1' })"
                                :recommended-file-size="$t('setting_file_size')" />
                        </div>
                        <div class="col-md-6">
                            <MobileImageInput id="mobile_banner" :label="$t('mobile_banner')" v-model="formData.mobile_banner"
                                recommended-size="1080 X 540 PX" recommended-ratio="2:1" :error="$errors(errors, 'mobile_banner')"
                                @pick="mediaLibraryModal('mobile_banner')" />
                        </div>
                        <div class="col-md-12">
                            <app-input type="editor" id="description" :label="$t('description')" v-model="formData.description"
                                :errors="$errors(errors, 'description')" />
                        </div>

                        <div class="col-md-3">
                            <app-input type="date" id="start_at" :label="$t('start_at')" label-required
                                v-model="formData.start_at" :errors="$errors(errors, 'start_at')" auto-apply
                                :placeholder="$t('dd/mm/yy hh:mm')" />

                        </div>
                        <div class="col-md-3">
                            <app-input type="date" id="end_at" :label="$t('end_at')" label-required v-model="formData.end_at"
                                :errors="$errors(errors, 'end_at')" auto-apply :placeholder="$t('dd/mm/yy hh:mm')" />

                        </div>
                        <div class="col-md-3">
                            <app-input id="type" type="select" :label="$t('type')" label-required :options="typeOptions"
                                list-value-field="name" v-model="formData.type" :errors="$errors(errors, 'type')"
                                :selected-disable="false" />
                        </div>
                        <div class="col-md-3">
                            <app-input id="is_active" type="select" :label="$t('status')"
                                :options="[{ id: 1, name: 'Active' }, { id: 0, name: 'Inactive' }]" list-value-field="name"
                                v-model="formData.is_active" :errors="$errors(errors, 'is_active')" :selected-disable="false" />
                        </div>

                        <div class="col-md-12">
                            <offer-product-picker :products="formData.products" :errors="$errors(errors, 'products')"
                                @add="addProductRows" />
                        </div>

                        <div class="col-md-12 mt-4" v-if="(formData.products ?? []).length">
                            <offer-product-table :products="formData.products" @remove="removeProductRow" />
                        </div>
                        <div class="mt-3">
                            <div class="col-12 d-flex justify-content-end gap-3">
                                <button class="btn btn-success text-white" @click.prevent="submit"
                                    :disabled="preloader || !formData.products.length">
                                    <app-button-loader v-if="preloader" />
                                    {{ $t("save") }}
                                </button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>


        <media-modal v-if="mediaModalActive" modal-id="media-modal" @selected="handleMediaSelected"
            @close="closeMediaModalActive" />
    </div>
</template>

<style scoped lang="scss"></style>
