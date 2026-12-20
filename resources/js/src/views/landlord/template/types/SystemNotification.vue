<script setup>
import {ref, onMounted} from "vue"
import {useToast} from "vue-toastification";
import usePermission from "@/composable/permission/usePermission.js";
import { Download } from "@iconoir/vue";

const {canAccess} = usePermission();

const props = defineProps({
    componentData: {}
})


const toast = useToast()
const formData = ref({})
const preloader = ref(false)

const getAllTags = ref({
    '{app_name}': 'the_profile_who_will_receive_the_notification',

})
const quillEditor = ref();
const insertVariables = (text) => {

}
const submit = () => {
    preloader.value = true
    // Axios.patch(`${NOTIFICATION_TEMPLATE_UPDATE}/${props.componentData.id}`, formData.value).then(({data}) => {
    //     toast.success(data?.message);
    // }).finally(() => preloader.value = false)
}

onMounted(() => {
    if (props.componentData) {
        formData.value.description = props.componentData?.custom_content ?? props.componentData?.default_content
    }
})


</script>

<template>
    <div class="row" v-if="componentData">
        <div class="col-md-8">
            <div class="form-group mb-4">
                <app-input type="text"
                           id="name"
                           :label="$t('subject')"
                           label-required
                           :placeholder="$t('subject')"
                           v-model="formData.description"/>
            </div>

            <div class="form-group mb-4">
                <button v-if="canAccess('landlord_email_template_update')"
                        type="submit"
                        class="btn btn-primary"
                        :disabled="preloader"
                        @click.prevent="submit">
                    <app-button-loader v-if="preloader"/>
                    <Download />
                    {{ $t('save_changes') }}
                </button>
            </div>

        </div>
        <div class="col-md-4">
            <div class="template-variables">
                <p class="title">{{ $t('template_variables') }}</p>
                <div class="variables">
                    <button v-for="(tag, index) in Object.keys(getAllTags)" :key="index"
                            class="btn btn-transparent btn-sm d-block text-muted m-0 text-start"
                            @click.prevent="insertVariables(tag)">
                        {{ tag }}
                    </button>
                </div>

            </div>
        </div>
    </div>
</template>




