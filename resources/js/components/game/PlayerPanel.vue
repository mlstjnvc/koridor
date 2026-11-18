<script setup lang="ts">
import { computed } from 'vue';
import { SIDES } from '@/lib/game/sides';
import type { GameState, MatchMode, MatchPlayer } from '@/types/game';

const props = defineProps<{
    state: GameState;
    players: MatchPlayer[];
    mode: MatchMode;
}>();

const rows = computed(() =>
    props.state.players.map((side) => ({
        side,
        // Pass-and-play: one user on every seat, so the seat name is what matters.
        name:
            props.mode === 'pass_and_play'
                ? SIDES[side].label
                : (props.players.find((p) => p.side === side)?.user.name ??
                  '—'),
        wallsLeft: props.state.walls_left[side] ?? 0,
        current:
            props.state.status === 'playing' && props.state.current === side,
        winner: props.state.winner === side,
    })),
);
</script>

<template>
    <ul class="grid grid-cols-2 gap-2 sm:grid-cols-4" aria-label="Players">
        <li
            v-for="row in rows"
            :key="row.side"
            class="flex min-w-0 items-center gap-2 rounded-lg border px-2.5 py-2 text-sm transition-colors"
            :class="
                row.current || row.winner
                    ? 'border-foreground/40 bg-muted'
                    : 'border-border'
            "
            :aria-current="row.current ? 'step' : undefined"
        >
            <span
                class="size-3 shrink-0 rounded-full"
                :style="{ background: SIDES[row.side].color }"
                aria-hidden="true"
            />
            <span class="min-w-0 flex-1 truncate font-medium">{{
                row.name
            }}</span>
            <span
                class="shrink-0 tabular-nums"
                :class="
                    row.current || row.winner
                        ? 'text-foreground'
                        : 'text-muted-foreground'
                "
                :title="`${row.wallsLeft} walls left`"
            >
                <span class="sr-only">walls left:</span>
                ▮ {{ row.wallsLeft }}
            </span>
        </li>
    </ul>
</template>
