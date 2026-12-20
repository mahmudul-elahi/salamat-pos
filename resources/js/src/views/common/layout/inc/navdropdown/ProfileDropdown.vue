<script setup>
import {computed} from "vue";
import {Dropdown} from "bootstrap";
import {urlGenerator} from "@/utils/urlGenerator.js";
import Axios from "@/services/axios/index.js";
import {LOGOUT} from "@/services/endpoints/app.js";
import {useAuth} from "@/services/auth/index.js";
import {LogOut, NavArrowRight, User} from "@iconoir/vue";
import {useSettingStore} from "@/stores/setting/setting.js";

const props = defineProps({
    profileData: {},
})

const profilePicture = computed(() => {
    const profileData = props.profileData;
    return profileData.profile_picture ?? urlGenerator('assets/images/placeholder/avatar.svg')
})
const settingStore = useSettingStore();
const {logout} = useAuth();
const handleLogout = () => {

    Axios.post(LOGOUT).then(async () => {
        closeDropdown();

        logout();
        await settingStore.fetchSettings();
    });
};
// Method to close the dropdown
const closeDropdown = () => {
    const dropdownElement = document.getElementById('dropdownMyProfileLink');
    const dropdown = Dropdown.getInstance(dropdownElement);
    if (dropdown) {
        dropdown.hide();
    }
};
</script>

<template>
    <li class="nav-item nav-profile dropdown" @click.stop>
        <a class="nav-link dropdown-toggle border-left py-2" href="#" role="button" id="dropdownMyProfileLink"
           data-bs-toggle="dropdown" aria-expanded="false">
            <div class="d-flex align-items-center flex-row-reverse gap-2">
                <div class="profile-skeleton-wrapper">
                    <div class="nav-profile-img">
                        <img :src="profilePicture" alt="profile-picture" class="rounded-circle"/>
                    </div>
                    <div class="nav-profile-text user-name">
                        <p class="mb-0 title">{{ profileData.name }}</p>
                        <p class="mb-0 mini-title">
                            <span>{{ profileData.role_name }}</span>
                        </p>
                    </div>
                </div>
            </div>

        </a>
        <div class="dropdown-menu dropdown-profile pd-menu" aria-labelledby="dropdownMyProfileLink">
            <div class="pd-user">
                <img :src="profilePicture" alt="profile-picture" class="pd-avatar">
                <div class="pd-user-text">
                    <div class="pd-name" :title="profileData.name">{{ profileData.name }}</div>
                    <div v-if="profileData.role_name || profileData.email" class="pd-sub"
                         :title="profileData.role_name || profileData.email">
                        {{ profileData.role_name || profileData.email }}
                    </div>
                </div>
            </div>

            <div class="pd-section-label">{{ $t('manage') }}</div>

            <router-link to="/profiles" class="pd-item" @click="closeDropdown">
                <span class="pd-item-icon"><User/></span>
                <span class="pd-item-label">{{ $t('my_profile') }}</span>
                <NavArrowRight class="pd-item-chevron"/>
            </router-link>

            <div class="pd-divider"></div>

            <button class="pd-logout" type="button" @click.prevent="handleLogout">
                <LogOut/>
                <span>{{ $t('logout') }}</span>
            </button>
        </div>
    </li>
</template>


<style scoped lang="scss">
.pd-menu {
    min-width: 280px;
    padding: 12px !important;
}

.pd-user {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 12px;
    border-radius: 10px;
    background: color-mix(in srgb, var(--primary) 8%, transparent);
}

.pd-avatar {
    width: 44px;
    height: 44px;
    border-radius: 50%;
    object-fit: cover;
    flex-shrink: 0;
}

.pd-user-text {
    min-width: 0;
}

.pd-name {
    font-size: 15px;
    font-weight: 600;
    color: var(--font-color);
    line-height: 1.3;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.pd-sub {
    font-size: 12px;
    color: var(--primary-paragraph);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.pd-section-label {
    padding: 14px 12px 6px;
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    color: var(--primary-paragraph);
}

.pd-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 9px 12px;
    border-radius: 8px;
    color: var(--font-color);
    font-size: 14px;
    font-weight: 500;
    text-decoration: none;
    transition: background-color 0.15s ease;

    &:hover {
        background: color-mix(in srgb, var(--font-color) 6%, transparent);

        .pd-item-chevron {
            transform: translateX(2px);
            opacity: 1;
        }
    }
}

.pd-item-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 30px;
    height: 30px;
    border-radius: 8px;
    background: color-mix(in srgb, var(--primary) 10%, transparent);
    color: var(--primary);

    svg {
        width: 16px;
        height: 16px;
    }
}

.pd-item-label {
    flex: 1;
}

.pd-item-chevron {
    width: 16px;
    height: 16px;
    opacity: 0.45;
    transition: transform 0.15s ease, opacity 0.15s ease;
}

.pd-divider {
    height: 1px;
    margin: 10px 0;
    background: var(--border-color);
}

.pd-logout {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    width: 100%;
    padding: 9px 12px;
    border: 1px solid color-mix(in srgb, #dc3545 25%, transparent);
    border-radius: 8px;
    background: color-mix(in srgb, #dc3545 6%, transparent);
    color: #dc3545;
    font-size: 14px;
    font-weight: 600;
    transition: background-color 0.15s ease, color 0.15s ease;

    svg {
        width: 16px;
        height: 16px;
    }

    &:hover {
        background: #dc3545;
        color: #fff;
    }
}
</style>
