<script setup>
import { ref, computed, onMounted } from "vue";
import draggable from "vuedraggable";
import { useI18n } from "vue-i18n";
import { useToast } from "vue-toastification";
import { Modal } from "bootstrap";
import { DragHandGesture, MediaImage, EyeClosed } from "@iconoir/vue";
import Axios from "@/services/axios/index.js";
import { SLIDERS_ORDER } from "@/services/endpoints/Ecommerce.js";

// Main sliders of one shop, dragged into the order the website shows them.
const props = defineProps({
    modalId: { type: String, default: "slider-order-modal" },
});
const emit = defineEmits(["close"]);

const { t } = useI18n();
const toast = useToast();

const shops = ref([]);          // [{ id, name, slides: [] }]
const activeShopId = ref(null);
const loading = ref(true);
const saving = ref(false);

const activeShop = computed(() => shops.value.find((shop) => shop.id === activeShopId.value));

const load = async () => {
    loading.value = true;
    try {
        const { data } = await Axios.get(SLIDERS_ORDER);
        const byShop = new Map();
        for (const slide of data ?? []) {
            if (!byShop.has(slide.tenant_id)) {
                byShop.set(slide.tenant_id, { id: slide.tenant_id, name: slide.tenant?.name ?? "-", slides: [] });
            }
            byShop.get(slide.tenant_id).slides.push({ ...slide, imageError: false });
        }
        shops.value = [...byShop.values()];
        // Open on the shop with the most slides: the one worth arranging.
        activeShopId.value = [...shops.value].sort((a, b) => b.slides.length - a.slides.length)[0]?.id ?? null;
    } catch (error) {
        toast.error(error?.response?.data?.message || "Failed to load sliders");
    } finally {
        loading.value = false;
    }
};

const close = () => {
    const element = document.getElementById(props.modalId);
    (element ? Modal.getInstance(element) : null)?.hide();
};

const save = async () => {
    if (!activeShop.value?.slides.length) return close();
    saving.value = true;
    try {
        const { data } = await Axios.patch(SLIDERS_ORDER, { ids: activeShop.value.slides.map((slide) => slide.id) });
        toast.success(data?.message);
        close();
    } catch (error) {
        toast.error(error?.response?.data?.message || "Failed to save the order");
    } finally {
        saving.value = false;
    }
};

onMounted(load);
</script>

<template>
    <app-modal :modal-id="modalId" :title="t('arrange_sliders')" :save-button-label="t('save_order')"
        :preloader="saving" @submit="save" @close="emit('close')">
        <template #body>
            <app-loader v-if="loading" />

            <p v-else-if="!shops.length" class="text-muted mb-0">{{ t('no_main_sliders') }}</p>

            <template v-else>
                <div v-if="shops.length > 1" class="order-shops mb-3">
                    <button v-for="shop in shops" :key="shop.id" type="button" class="order-shops__tab"
                        :class="{ 'is-active': shop.id === activeShopId }" @click="activeShopId = shop.id">
                        {{ shop.name }} <span>{{ shop.slides.length }}</span>
                    </button>
                </div>

                <p class="order-hint">{{ t('arrange_sliders_hint') }}</p>

                <draggable :key="activeShopId" :list="activeShop.slides" item-key="id" tag="ol" class="order-list"
                    ghost-class="order-ghost" chosen-class="order-chosen" :force-fallback="true"
                    :fallback-tolerance="3" :animation="200" easing="cubic-bezier(0.25, 1, 0.5, 1)">
                    <template #item="{ element, index }">
                        <li class="order-item" :class="{ 'is-inactive': !element.is_active }">
                            <DragHandGesture class="order-item__grip" />
                            <span class="order-item__pos">{{ index + 1 }}</span>
                            <div class="order-item__thumb">
                                <img v-if="element.image && !element.imageError" :src="element.image" alt=""
                                    draggable="false" @error="element.imageError = true" />
                                <MediaImage v-else />
                            </div>
                            <span class="order-item__title">{{ element.heading || '-' }}</span>
                            <span v-if="!element.is_active" class="order-item__badge">
                                <EyeClosed width="13" height="13" /> {{ t('hidden_on_website') }}
                            </span>
                        </li>
                    </template>
                </draggable>
            </template>
        </template>
    </app-modal>
</template>

<style scoped lang="scss">
.order-shops {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;

    &__tab {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        height: 32px;
        padding: 0 12px;
        border: 1px solid var(--border-color);
        border-radius: 6px;
        background: var(--white);
        color: var(--font-color);
        font-size: 13px;
        font-weight: 500;
        transition: border-color 0.2s ease, background-color 0.2s ease;

        span {
            padding: 0 6px;
            border-radius: 4px;
            background: color-mix(in srgb, var(--font-color) 8%, transparent);
            font-size: 11px;
        }

        &.is-active {
            border-color: #2b8768;
            background: #2b876812;
            color: #2b8768;
            font-weight: 600;
        }
    }
}

.order-hint {
    margin-bottom: 12px;
    font-size: 13px;
    color: var(--secondary-font-color, #6b7280);
}

.order-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 8px;
}

.order-item {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 8px 12px 8px 10px;
    border: 1px solid var(--border-color);
    border-radius: 6px;
    background: var(--white);
    cursor: grab;
    user-select: none;
    transition: border-color 0.2s ease, box-shadow 0.2s ease;

    &:hover {
        border-color: #2b876866;
    }

    &__grip {
        width: 18px;
        height: 18px;
        flex-shrink: 0;
        color: var(--secondary-font-color, #9ca3af);
    }

    &__pos {
        width: 24px;
        height: 24px;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 6px;
        background: #2b876815;
        color: #2b8768;
        font-size: 12px;
        font-weight: 700;
    }

    &__thumb {
        width: 120px;
        height: 44px;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
        border-radius: 5px;
        background: color-mix(in srgb, var(--font-color) 6%, transparent);
        color: var(--secondary-font-color, #9ca3af);

        img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            pointer-events: none;
        }
    }

    &__title {
        flex: 1;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        font-size: 14px;
        font-weight: 600;
        color: var(--font-color);
    }

    &__badge {
        display: inline-flex;
        align-items: center;
        gap: 4px;
        flex-shrink: 0;
        padding: 2px 7px;
        border-radius: 4px;
        background: rgba(220, 38, 38, 0.08);
        color: #dc2626;
        font-size: 11px;
        font-weight: 600;
    }

    &.is-inactive &__thumb img {
        opacity: 0.5;
    }
}

.order-ghost {
    opacity: 0.35;
}

.order-chosen {
    border-color: #2b8768;
    box-shadow: 0 6px 18px rgba(0, 0, 0, 0.12);
    cursor: grabbing;
}

@media (max-width: 575px) {
    .order-item__thumb { width: 72px; height: 32px; }
    .order-item__badge { display: none; }
}
</style>
