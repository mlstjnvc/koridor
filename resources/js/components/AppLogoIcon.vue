<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<!-- App icon: red rounded square, white border, white "K". Same artwork as public/favicon.svg. -->
<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 64 64"
        :class="className"
        v-bind="$attrs"
    >
        <rect
            x="3"
            y="3"
            width="58"
            height="58"
            rx="13"
            fill="#DC2626"
            stroke="#FFFFFF"
            stroke-width="4"
        />
        <path
            fill="#FFFFFF"
            d="M17 15h9v14l10-14h11L34.5 31.5 48 49H37L26 34.5V49h-9z"
        />
    </svg>
</template>
