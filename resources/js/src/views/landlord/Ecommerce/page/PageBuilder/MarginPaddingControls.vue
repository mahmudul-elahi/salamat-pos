<script setup>
defineProps({
    node: { type: Object, required: true },
})
</script>

<template>
    <div class="spacing-controls mb-3">
        <label class="form-label d-block">{{ $t('margin_px_outside_space') }}</label>
        <div class="d-flex gap-2 mb-2">
            <input type="number" min="0" class="form-control" v-model="node.props.margin_top" :placeholder="$t('top')" />
            <input type="number" min="0" class="form-control" v-model="node.props.margin_right" :placeholder="$t('right')" />
            <input type="number" min="0" class="form-control" v-model="node.props.margin_bottom" :placeholder="$t('bottom')" />
            <input type="number" min="0" class="form-control" v-model="node.props.margin_left" :placeholder="$t('left')" />
        </div>

        <label class="form-label d-block">{{ $t('padding_px_inside_space') }}</label>
        <div class="d-flex gap-2">
            <input type="number" min="0" class="form-control" v-model="node.props.padding_top" :placeholder="$t('top')" />
            <input type="number" min="0" class="form-control" v-model="node.props.padding_right" :placeholder="$t('right')" />
            <input type="number" min="0" class="form-control" v-model="node.props.padding_bottom" :placeholder="$t('bottom')" />
            <input type="number" min="0" class="form-control" v-model="node.props.padding_left" :placeholder="$t('left')" />
        </div>
    </div>
</template>
