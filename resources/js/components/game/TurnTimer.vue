<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { remainingMs } from '@/lib/game/clock';

const props = defineProps<{
    deadline: string;
    /** Server clock minus local clock, in ms. */
    offset: number;
    /** Full length of a turn, for the progress bar. */
    totalSeconds: number;
    /** Whose clock it is, e.g. "Your" or "South's". */
    owner: string;
}>();

const now = ref(Date.now());
let timer: number | undefined;

onMounted(() => {
    timer = window.setInterval(() => (now.value = Date.now()), 200);
});
onBeforeUnmount(() => window.clearInterval(timer));

const left = computed(() =>
    remainingMs(props.deadline, now.value, props.offset),
);
const seconds = computed(() => Math.ceil(left.value / 1000));
const fraction = computed(() =>
    Math.min(1, left.value / (props.totalSeconds * 1000)),
);
const tone = computed(() =>
    seconds.value <= 5
        ? 'var(--danger-text)'
        : seconds.value <= 10
          ? 'var(--side-north)'
          : 'var(--foreground)',
);
</script>

<template>
    <div
        class="flex items-center gap-3"
        role="timer"
        :aria-label="`${owner} time: ${seconds} seconds left`"
    >
        <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-muted">
            <div
                class="h-full rounded-full transition-[width] duration-200 ease-linear"
                :style="{ width: `${fraction * 100}%`, background: tone }"
            />
        </div>
        <span
            class="w-10 text-right text-sm font-semibold tabular-nums"
            :style="{ color: tone }"
            aria-hidden="true"
        >
            {{ seconds }}s
        </span>
    </div>
</template>
