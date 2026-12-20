<script setup>
import {ref} from 'vue';
import Navbar from "@/views/common/layout/inc/Navbar.vue";
import {useProfileStore} from "@/stores/profile/profile.js";
import {storeToRefs} from "pinia";
import {useSettingStore} from "@/stores/setting/setting.js";
import LandlordSidebar from "@/views/common/layout/inc/LandlordSidebar.vue";
import CommandPalette from "@/views/common/layout/inc/CommandPalette.vue";
import PageScrollbar from "@/views/common/layout/inc/PageScrollbar.vue";

// Reactive variable to track scroll position
const scrollTop = ref(0);

//
const store = useProfileStore();
const {profileData} = storeToRefs(store);
// setting

const settingStore = useSettingStore();
const {settings} = storeToRefs(settingStore);

// Scroll event handler
const handleScroll = (event) => {
    scrollTop.value = event.currentTarget.scrollTop;

    // Add or remove scroller style on the navbar based on scroll position
    const navbar = document.getElementById('navbar-top');
    if (scrollTop.value > 10) {
        navbar.classList.add('add-scroller-style');
    } else {
        navbar.classList.remove('add-scroller-style');
    }

    // Show or hide the back to top button based on scroll position
    const backToTop = document.getElementById('backToTop');
    if (scrollTop.value > 150) {
        backToTop.classList.add('view');
    }
};

// Runs between the old page fading out and the new one fading in, so the new
// page starts at the top and the jump is never visible.
const scrollToTop = () => {
    document.getElementById('scrollerContainer')?.scrollTo({ top: 0 });
    window.scrollTo({ top: 0 });
};

// Function to remove the active class from the sidebar
const sidebarOffCanvas = () => {
    const sidebar = document.querySelector('.sidebar-off-canvas.active');
    if (sidebar) {
        sidebar.classList.remove('active');
    }
}
</script>

<template>
    <!-- Main dashboard layout container with a scroll event listener -->
    <div class="dashboard-layout position-relative"
         @scroll="handleScroll"
         id="scrollerContainer">

        <!-- Navbar component with profile data passed as a prop -->
        <navbar :profile-data="profileData"/>
        <!-- Landlord Sidebar-->
        <landlord-sidebar v-click-outside="sidebarOffCanvas" :setting-data="settings"/>

        <div class="sidebar-overlay"></div>
        <div class="content-corner" aria-hidden="true"></div>
        <!-- Hidden page search: Ctrl+K / Win+K (⌘K on Mac). No button on purpose. -->
        <command-palette/>
        <!-- Floating page scrollbar; the browser's own is hidden (no width = no shake). -->
        <page-scrollbar/>
        <!-- Main content area where router views will be rendered -->
        <div class="main-panel">
            <!-- The wrapper div gives <transition> one element to animate, whatever
                 the page's own root looks like. Keyed by route name so a page that
                 only changes params (edit-sale/1 → 2) is reused, as before. -->
            <router-view v-slot="{ Component, route }">
                <transition name="page" mode="out-in" @after-leave="scrollToTop">
                    <div :key="route.name ?? route.path" class="page-view">
                        <component :is="Component"/>
                    </div>
                </transition>
            </router-view>
        </div>
    </div>
</template>

<style scoped>
/* Add your component-specific styles here */
</style>
