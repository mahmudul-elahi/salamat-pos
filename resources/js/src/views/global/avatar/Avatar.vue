<script>
import {computed, ref} from "vue"

export default {
    name: "Avatar",
    props: {
        image: String,
        name: String,
        size: {
            default: 40
        },
        active: String
    },

    setup(props) {
        const titleFilter = computed(() => {
            const name = props.name || 'A V'
            const parts = name.split(' ')
            const first = parts[0] ? parts[0][0] : ''
            const last = parts.length > 1 ? parts[parts.length - 1][0] : ''
            return `${first}${last}`.toUpperCase()
        })

        const brokenImage = ref(null)
        const picture = computed(() => props.image !== brokenImage.value ? props.image : null)

        return {titleFilter, brokenImage, picture}
    }

}
</script>

<template>
    <div class="avatar-wrapper">
        <img v-if="picture"
             :src="picture"
             class="rounded-circle has-image" alt="image"
             @error="brokenImage = image">
        <div v-else class="no-image fw-semibold">
            {{ titleFilter }}
        </div>
    </div>
</template>

<style scoped lang="scss">

</style>
