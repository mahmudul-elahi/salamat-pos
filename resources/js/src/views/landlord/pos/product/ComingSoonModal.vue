<script setup>
import appI18n from '@/i18n';
import { computed, onMounted, ref } from 'vue';
import Axios from "@/services/axios/index.js";
import { PRODUCT_VARIANT_SHOW, PRODUCTS_STATUS } from "@/services/endpoints/landlord.js";
import { useToast } from "vue-toastification";
import useEmitter from "@/composable/emitter/useEmitter.js";
import Avatar from "@/views/global/avatar/Avatar.vue";

const props = defineProps({
    modalId: String,
    productId: [String, Number],
    tableId: String,
})

const emit = defineEmits(['close'])
const toast = useToast()
const emitter = useEmitter()

const preloader = ref(false)
const saving = ref(false)
const errors = ref({})
const product = ref({})
const isAlreadyComingSoon = ref(false)
const form = ref({
    variants: [],
    is_prebook: false,
    booking_amount: '',
})

const title = computed(() => isAlreadyComingSoon.value ? 'Edit Coming Soon Details' : 'Mark as Coming Soon')

const variantLabels = (variant) => (variant.attribute_values ?? []).map(value => value.value).filter(Boolean)

const fieldError = (key) => errors.value[key]?.[0]

const fetchProduct = async () => {
    preloader.value = true
    try {
        const { data } = await Axios.get(PRODUCT_VARIANT_SHOW(props.productId))
        product.value = data
        isAlreadyComingSoon.value = Number(data.a_status) === 7
        form.value = {
            variants: (data.variants ?? []).map(variant => ({
                id: variant.id,
                labels: variantLabels(variant),
                image: variant.image,
                expected_price: Number(variant.sale_price) > 0 ? Number(variant.sale_price) : '',
            })),
            is_prebook: (data.variants ?? []).some(variant => !!variant.is_prebook),
            booking_amount: data.booking_amount ?? '',
        }
    } catch (error) {
        toast.error(appI18n.global.t('failed_to_load_the_product'))
        emit('close')
    } finally {
        preloader.value = false
    }
}

const submit = async () => {
    errors.value = {}
    saving.value = true
    try {
        const { data } = await Axios.post(`${PRODUCTS_STATUS}/${props.productId}`, {
            status: 7,
            type: 'coming_soon',
            variants: form.value.variants.map(({ id, expected_price }) => ({ id, expected_price })),
            is_prebook: form.value.is_prebook,
            booking_amount: form.value.is_prebook ? form.value.booking_amount : null,
        })
        toast.success(data.message)
        emitter.emit('reload-' + props.tableId)
        emit('close')
    } catch (error) {
        if (error.response?.status === 422) {
            errors.value = error.response.data.errors ?? {}
        } else {
            toast.error(error.response?.data?.message ?? 'Failed to save')
        }
    } finally {
        saving.value = false
    }
}

onMounted(() => fetchProduct())
</script>

<template>
    <app-modal :modal-id="modalId" :title="title" :preloader="saving" modal-size="large" :save-button-label="$t('save')"
        @submit="submit" @close="emit('close')">
        <template v-slot:body>
            <app-loader v-if="preloader" />

            <div v-else class="coming-soon">
                <div class="product-head">
                    <avatar :image="product.thumbnail_image" name="product" />
                    <div class="product-name" :title="product.name">{{ product.name }}</div>
                    <span class="status-pill">{{ $t('coming_soon') }}</span>
                </div>

                <section class="cs-section">
                    <div class="section-title">{{ $t('expected_price') }} <span class="text-danger">*</span></div>
                    <div class="section-hint">Shown on the website as "৳ 25,000 (Expected)". It becomes the variant's price, with no discount.</div>
                    <div v-if="fieldError('variants')" class="text-danger small mb-2">{{ fieldError('variants') }}</div>

                    <div v-for="(variant, index) in form.variants" :key="variant.id" class="price-row">
                        <div class="price-row__identity">
                            <avatar :image="variant.image" name="variant" />
                            <div class="chip-group">
                                <span v-for="label in variant.labels" :key="label" class="chip">{{ label }}</span>
                                <span v-if="!variant.labels.length" class="text-muted small">Variant {{ index + 1 }}</span>
                            </div>
                        </div>
                        <div class="price-row__input">
                            <div class="input-group">
                                <span class="input-group-text">৳</span>
                                <input type="number" min="0" class="form-control" v-model.number="variant.expected_price"
                                    :id="`expected_price_${variant.id}`" placeholder="25000"
                                    :class="{ 'is-invalid': fieldError(`variants.${index}.expected_price`) }" />
                            </div>
                            <div v-if="fieldError(`variants.${index}.expected_price`)" class="text-danger small mt-1">
                                {{ fieldError(`variants.${index}.expected_price`) }}
                            </div>
                        </div>
                    </div>
                </section>

                <section class="prebook-card" :class="{ 'prebook-card--on': form.is_prebook }">
                    <label class="prebook-card__head" for="coming_soon_prebook">
                        <div>
                            <div class="section-title mb-0">{{ $t('allow_pre_booking') }}</div>
                            <div class="section-hint mb-0">{{ $t('customers_can_book_it_now_by_paying_the_booking_money') }}</div>
                        </div>
                        <div class="form-check form-switch mb-0">
                            <input class="form-check-input" type="checkbox" role="switch" id="coming_soon_prebook"
                                v-model="form.is_prebook" />
                        </div>
                    </label>

                    <div v-if="form.is_prebook" class="prebook-card__body">
                        <label class="field-label" for="booking_amount">{{ $t('booking_money') }} <span class="text-danger">*</span></label>
                        <div class="input-group booking-input">
                            <span class="input-group-text">৳</span>
                            <input type="number" min="0" id="booking_amount" class="form-control"
                                v-model.number="form.booking_amount" placeholder="2000"
                                :class="{ 'is-invalid': fieldError('booking_amount') }" />
                        </div>
                        <div v-if="fieldError('booking_amount')" class="text-danger small mt-1">
                            {{ fieldError('booking_amount') }}
                        </div>
                    </div>
                </section>
            </div>
        </template>
    </app-modal>
</template>

<style scoped lang="scss">
.product-head {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px 14px;
    margin-bottom: 20px;
    background: #f8f9fb;
    border: 1px solid #eef0f4;
    border-radius: 10px;
}

.product-name {
    flex: 1 1 0;
    min-width: 0;
    font-weight: 600;
    color: #1f2937;
    line-height: 1.35;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}

.status-pill {
    flex-shrink: 0;
    padding: 3px 10px;
    border-radius: 20px;
    background: #eef2ff;
    color: #4f46e5;
    border: 1px solid #e0e7ff;
    font-size: 0.72rem;
    font-weight: 600;
    white-space: nowrap;
}

.cs-section {
    margin-bottom: 20px;
}

.section-title {
    font-weight: 600;
    color: #1f2937;
    margin-bottom: 2px;
}

.section-hint {
    font-size: 0.8rem;
    color: #8a94a6;
    margin-bottom: 12px;
}

.field-label {
    display: block;
    font-size: 0.72rem;
    font-weight: 600;
    color: #8a94a6;
    text-transform: uppercase;
    letter-spacing: 0.4px;
    margin-bottom: 6px;
}

.price-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
    padding: 10px 14px;
    border: 1px solid #eef0f4;
    border-radius: 10px;

    & + & {
        margin-top: 8px;
    }

    @media (max-width: 576px) {
        flex-direction: column;
        align-items: stretch;
    }

    &__identity {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    &__input {
        flex: 0 0 220px;

        @media (max-width: 576px) {
            flex-basis: auto;
        }
    }
}

.chip-group {
    display: flex;
    flex-wrap: wrap;
    gap: 5px;
}

.chip {
    padding: 3px 10px;
    border-radius: 20px;
    background: #f0f2f5;
    color: #3d4a5c;
    border: 1px solid #e4e8ef;
    font-size: 0.76rem;
    font-weight: 500;
    white-space: nowrap;
}

.prebook-card {
    border: 1px solid #eef0f4;
    border-radius: 10px;
    transition: border-color 0.15s, background 0.15s;

    &--on {
        border-color: #c7d2fe;
        background: #fafaff;
    }

    &__head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        padding: 14px;
        margin: 0;
        cursor: pointer;
    }

    &__body {
        padding: 14px;
        border-top: 1px dashed #c7d2fe;
    }

    .form-check-input {
        width: 2.4em;
        height: 1.3em;
        cursor: pointer;

        &:checked {
            background-color: #6366f1;
            border-color: #6366f1;
        }
    }
}

.booking-input {
    max-width: 220px;
}
</style>
