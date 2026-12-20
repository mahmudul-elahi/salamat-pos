<script setup>
import { ref, onMounted, computed } from "vue";
import { useI18n } from "vue-i18n";
import { LogIn, LogOut, Pause, Play } from "@iconoir/vue";
import Axios from "@/services/axios";
import { HRM_ATTENDANCES } from "@/services/endpoints/hrm.js";
import PunchModal from "./PunchModal.vue";
import BreakModal from "./BreakModal.vue";

const { t } = useI18n();

const punchedIn   = ref(false);
const todayStatus = ref({});
const isModalActive      = ref(false);
const isBreakModalActive = ref(false);

const onBreak = computed(() => todayStatus.value?.on_break ?? false);

const fetchStatus = () => {
    Axios.get(`${HRM_ATTENDANCES}/today`)
        .then(({ data }) => {
            punchedIn.value   = !!data.punched_in;
            todayStatus.value = data;
        })
        .catch(() => {});
};

const onSuccess = () => fetchStatus();

onMounted(fetchStatus);
</script>

<template>
    <li class="nav-item d-flex align-items-center gap-2 punch-attendance-wrap">

        <!-- Break button -->
        <button v-if="punchedIn" type="button"
            class="punch-btn"
            :class="onBreak ? 'punch-btn--break-active' : 'punch-btn--break'"
            :title="onBreak ? t('end_break') : t('take_break')"
            @click="isBreakModalActive = true">
            <span class="punch-btn__icon">
                <component :is="onBreak ? Play : Pause" width="14" height="14" />
            </span>
            <span class="punch-btn__label">{{ onBreak ? t('end_break') : t('take_break') }}</span>
        </button>

        <!-- Punch In / Out button -->
        <button type="button"
            class="punch-btn"
            :class="punchedIn ? 'punch-btn--out' : 'punch-btn--in'"
            :title="punchedIn ? t('punch_out') : t('punch_in')"
            @click="isModalActive = true">
            <span class="punch-btn__icon">
                <component :is="punchedIn ? LogOut : LogIn" width="14" height="14" />
            </span>
            <span class="punch-btn__label">{{ punchedIn ? t('punch_out') : t('punch_in') }}</span>
        </button>

    </li>

    <punch-modal v-if="isModalActive" modal-id="punch-attendance-modal"
        :mode="punchedIn ? 'out' : 'in'" :today-status="todayStatus"
        @close="isModalActive = false" @success="onSuccess" />

    <break-modal v-if="isBreakModalActive" modal-id="break-modal"
        :today-status="todayStatus"
        @close="isBreakModalActive = false" @success="onSuccess" />
</template>

<style scoped lang="scss">
.punch-attendance-wrap {
    padding: 0 4px;

    @media (max-width: 575px) {
        padding: 0;
        gap: 6px !important;
    }
}

/* Phones: round icon-only buttons. The label stays for screen readers and
   the button's title shows it on hover. */
@media (max-width: 575px) {
    .punch-btn {
        padding: 6px;

        .punch-btn__icon {
            width: 24px;
            height: 24px;
        }

        .punch-btn__label {
            position: absolute;
            width: 1px;
            height: 1px;
            overflow: hidden;
            clip: rect(0 0 0 0);
            white-space: nowrap;
        }
    }
}

.punch-btn {
    // Soft tinted buttons: each keeps its colour (--tone) as text, icon and
    // a light fill instead of a solid gradient with a glow.
    --tone: 16, 185, 129;
    display: inline-flex;
    align-items: center;
    gap: 7px;
    height: 36px;
    padding: 0 12px 0 6px;
    border: 1px solid rgba(var(--tone), 0.28);
    border-radius: 6px;
    background: rgba(var(--tone), 0.1);
    color: rgb(var(--tone));
    font-size: 0.8rem;
    font-weight: 600;
    letter-spacing: 0.1px;
    cursor: pointer;
    white-space: nowrap;
    transition: background-color 0.2s ease, border-color 0.2s ease, color 0.2s ease;

    &:hover {
        background: rgba(var(--tone), 0.16);
        border-color: rgba(var(--tone), 0.45);
    }

    &:active {
        background: rgba(var(--tone), 0.22);
    }

    &:focus-visible {
        outline: 2px solid rgba(var(--tone), 0.5);
        outline-offset: 2px;
    }

    &__icon {
        display: flex;
        align-items: center;
        justify-content: center;
        width: 24px;
        height: 24px;
        border-radius: 5px;
        background: rgb(var(--tone));
        color: #fff;
        flex-shrink: 0;
    }

    &__label {
        line-height: 1;
    }

    &--in {
        --tone: 16, 160, 112;
    }

    &--out {
        --tone: 220, 38, 38;
    }

    &--break {
        --tone: 217, 119, 6;
    }

    &--break-active {
        --tone: 79, 70, 229;
    }
}
</style>
