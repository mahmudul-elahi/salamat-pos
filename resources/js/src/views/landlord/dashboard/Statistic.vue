<script setup lang="ts">
import { ArrowEmailForward, Cart, CartPlus } from "@iconoir/vue";
import CardSkeleton from "@/views/common/skeleton/CardSkeleton.vue";
import { numberWithCurrencySymbol } from "@/utils/helper";

defineProps<{ statistics?: Record<string, any>; loading: boolean }>();
</script>

<template>
    <card-skeleton v-if="loading"/>
    <div class="row g-4 mb-4" v-else>
        <div class="col-xl-3 col-md-6">
            <div class="card card-icon-bg card-icon-bg-primary o-hidden mb-30 text-center">
                <div class="card-body d-flex gap-2">
                    <Cart />
                    <div class="content">
                        <p class="para">{{ $t('sales') }}</p>
                        <p class="highlight-para">
                            {{ statistics?.total_sale_amount != null ? numberWithCurrencySymbol(statistics.total_sale_amount) : '-' }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card card-icon-bg card-icon-bg-primary o-hidden mb-30 text-center">
                <div class="card-body d-flex gap-2">
                    <CartPlus />
                    <div class="content">
                        <p class="para">{{ $t('purchases') }}</p>
                        <p class="highlight-para">
                            {{ statistics?.total_purchases_amount != null ? numberWithCurrencySymbol(statistics.total_purchases_amount) : '-' }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card card-icon-bg card-icon-bg-primary o-hidden mb-30 text-center">
                <div class="card-body d-flex gap-2">
                    <ArrowEmailForward />
                    <div class="content">
                        <p class="para">{{ $t('sale_return') }}</p>
                        <p class="highlight-para">
                            {{ statistics?.total_sale_return_amount != null ? numberWithCurrencySymbol(statistics.total_sale_return_amount) : '-' }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-xl-3 col-md-6">
            <div class="card card-icon-bg card-icon-bg-primary o-hidden mb-30 text-center">
                <div class="card-body d-flex gap-2">
                    <span class="rotate">
                        <ArrowEmailForward />
                    </span>
                    <div class="content">
                        <p class="para">{{ $t('purchase_return') }}</p>
                        <p class="highlight-para">
                            {{ statistics?.total_purchases_return_amount != null ? numberWithCurrencySymbol(statistics.total_purchases_return_amount) : '-' }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<style scoped lang="scss">
.card-icon-bg .card-body {
    align-items: center;
    gap: 16px !important;

    .content {
        margin: 0;
    }

    // Keeps the mirrored icon level with the other three.
    .rotate {
        display: flex;
    }

    // Four cards beside the sidebar on a laptop: keep long amounts on one line.
    @media (min-width: 1200px) and (max-width: 1599px) {
        gap: 10px !important;
        padding: 16px;

        svg {
            width: 40px;
            height: 40px;
            padding: 10px;
        }

        .content .highlight-para {
            font-size: 16px;
        }
    }
}
</style>
