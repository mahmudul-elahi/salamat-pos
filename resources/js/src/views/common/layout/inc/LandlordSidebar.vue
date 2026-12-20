<script setup>
import { ref, onMounted } from 'vue';
import { Collapse } from 'bootstrap'
import { Xmark, NavArrowDown } from '@iconoir/vue';
import useSidebarMenu from '@/composable/sidebar/useSidebarMenu.js';


const props = defineProps({
    settingData: {},
});

const sidebarData = useSidebarMenu();
const activeMenu = ref('');
const sidebarStatus = ref('open');
const menuChanged = (e) => {
    const toggleMenu = document.querySelector('.collapse.show');
    if (toggleMenu) {
        const collapseInstance = Collapse.getInstance(toggleMenu);
        if (collapseInstance) {
            collapseInstance.hide();
        } else {
            new Collapse(toggleMenu).hide();
        }
    }
    activeMenu.value = '';
};
const removeSidebarActive = (e) => {
    e.stopPropagation();
    const sidebar = document.querySelector(".sidebar-off-canvas");
    if (sidebar.classList.contains("active")) {
        sidebar.classList.remove("active");
    }

};
const SideBarNav = ref();
onMounted(() => {
    let element = SideBarNav.value.querySelectorAll('[data-bs-toggle="collapse"]');

    element.forEach((e) => {
        let sibling = e.nextElementSibling;
        if (sibling.classList.contains('collapse')) {
            const child = sibling.querySelectorAll('li .active');
            if (child.length) {
                activeMenu.value = e.getAttribute('aria-controls');
            }
        }
    });
});
const sidebarOffCanvas = () => {
    const sidebar = document.querySelector('.sidebar-off-canvas.active');
    if (sidebar) sidebar.classList.remove('active');
};
</script>

<template>
    <nav ref="SideBarNav" class="sidebar sidebar-off-canvas" id="sidebar">
        <router-link :to="{ name: 'dashboard' }" class="navbar-brand" @click="menuChanged">
            <img :src="settingData.company_logo" alt="brand-logo" />
        </router-link>
        <div class="rounded-box sidebar-close-icon" @click="removeSidebarActive">
            <Xmark />
        </div>

        <div class="sidebar-scroll">
        <ul class="nav responsive-nav" id="linkContainer">
            <template v-for="(item, index) in sidebarData" :key="index">
                <li v-if="item.isTitle" class="nav-item nav-menu-title">
                    <span>{{ item.name }}</span>
                </li>
                <li v-if="item.permission === true && !item.submenu" class="nav-item single-list" @click="menuChanged">
                    <router-link :to="item.id ? '#' + item.id : item.url" class="nav-link" @click="sidebarOffCanvas">
                        <div class="icon-wrapper">
                            <component :is="item.icon" />
                        </div>
                        <span v-if="!item.submenu" class="menu-title">{{ item.name }}</span>
                    </router-link>
                </li>
                <li v-if="item.permission && item.id && item.submenu" class="nav-item single-list nav-item-dropdown"
                    :class="{ 'dropdown dropend': sidebarStatus !== 'open' }">
                    <a class="nav-link collapsible" :class="{ active: activeMenu === item.id }"
                        :data-bs-toggle="sidebarStatus === 'open' ? 'collapse' : 'dropdown'" :href="`#${item.id}`"
                        role="button" aria-expanded="false" :aria-controls="item.id">
                        <div class="icon-wrapper">
                            <component :is="item.icon" />
                        </div>
                        <div class="w-100 d-flex justify-content-between align-items-center menu-title gap-2">
                            <span>{{ item.name }}</span>
                            <div class="rotate-a">
                                <NavArrowDown />
                            </div>
                        </div>
                    </a>
                    <div class="sidebarDropdownItems pb-2" :class="{
                        collapse: sidebarStatus === 'open',
                        'dropdown-menu shadow-sm border-0': sidebarStatus !== 'open',
                        show: sidebarStatus === 'open' && activeMenu === item.id,
                    }" data-bs-parent="#linkContainer"
                        :style="sidebarStatus === 'open' ? 'position: relative; inset: none; margin: 0px; transform: none' : ''"
                        :id="item.id">
                        <ul class="nav flex-column sub-menu my-0">
                            <template v-for="(menu, index) in item.submenu" :key="index">
                                <li v-if="menu.permission" class="nav-item" @click="activeMenu = item.id">
                                    <router-link :to="menu.url" class="nav-link">
                                        <span class="submenu-title">{{ menu.name }}</span>
                                    </router-link>
                                </li>
                            </template>
                        </ul>
                    </div>
                </li>
            </template>
        </ul>
        </div>
    </nav>
</template>

<style lang="scss"></style>
