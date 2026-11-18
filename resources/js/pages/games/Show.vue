<script setup lang="ts">
import { Form, Head, Link, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { computed, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { SIDES } from '@/lib/game/sides';
import { lobby } from '@/routes';
import { show as showGame } from '@/routes/games';
import { store as startMatch } from '@/routes/games/matches';
import {
    abandon as abandonMatch,
    join as joinMatch,
    show as showMatch,
} from '@/routes/matches';
import type { OpenMatchSummary, Side } from '@/types/game';

const props = defineProps<{
    game: { name: string; slug: string; turn_seconds: number };
    openMatch: OpenMatchSummary | null;
}>();

defineOptions({
    layout: (props: { game: { name: string; slug: string } }) => ({
        breadcrumbs: [
            { title: 'Lobby', href: lobby() },
            { title: props.game.name, href: showGame(props.game.slug) },
        ],
    }),
});

const counts = [2, 3, 4] as const;
const seatOrder: Record<number, Side[]> = {
    2: ['south', 'north'],
    3: ['south', 'west', 'north'],
    4: ['south', 'west', 'north', 'east'],
};

const waiting = computed(() => props.openMatch?.status === 'waiting');

const seats = computed(() => {
    const m = props.openMatch;
    if (!m) {
        return [];
    }

    return seatOrder[m.player_count].map((side) => ({
        side,
        name: m.players.find((p) => p.side === side)?.name ?? null,
    }));
});

// Live: reload when this game's match opens, fills, starts or ends.
// Seated players jump to the board as soon as their online match starts.
useEcho<{ game: string }>('lobby', '.lobby.updated', (e) => {
    if (e.game === props.game.slug) {
        router.reload({ only: ['openMatch'] });
    }
});
watch(
    () => props.openMatch,
    (m) => {
        if (m && m.status !== 'waiting' && m.is_player && m.mode === 'online') {
            router.visit(showMatch(m.id));
        }
    },
);

/** Returning false from onBefore cancels the Inertia visit. */
function confirmEnd(): boolean {
    return window.confirm('End this match for everyone? It cannot be resumed.');
}
</script>

<template>
    <Head :title="game.name" />

    <div class="mx-auto flex w-full max-w-xl flex-col gap-6 p-4">
        <h1 class="text-2xl font-semibold">{{ game.name }}</h1>

        <!-- waiting room -->
        <section
            v-if="openMatch && waiting"
            class="flex flex-col gap-4 rounded-xl border p-4"
            aria-live="polite"
        >
            <div>
                <h2 class="font-medium">
                    Online match · {{ openMatch.player_count }} players
                </h2>
                <p class="text-sm text-muted-foreground">
                    Starts automatically when every seat is taken ({{
                        openMatch.seats_taken
                    }}/{{ openMatch.player_count }}).
                </p>
            </div>

            <ul class="grid grid-cols-2 gap-2">
                <li
                    v-for="seat in seats"
                    :key="seat.side"
                    class="flex min-w-0 items-center gap-2 rounded-lg border px-3 py-2 text-sm"
                    :class="
                        seat.name ? '' : 'border-dashed text-muted-foreground'
                    "
                >
                    <span
                        class="size-3 shrink-0 rounded-full"
                        :style="{ background: SIDES[seat.side].color }"
                        aria-hidden="true"
                    />
                    <span class="truncate">
                        {{ seat.name ?? `${SIDES[seat.side].label} — free` }}
                    </span>
                </li>
            </ul>

            <Form
                v-if="openMatch.can_join"
                v-slot="{ errors, processing }"
                v-bind="joinMatch.form(openMatch.id)"
            >
                <Button
                    type="submit"
                    size="lg"
                    class="w-full"
                    :disabled="processing"
                >
                    Take a seat
                </Button>
                <InputError :message="errors.match" />
            </Form>
            <p v-else-if="openMatch.is_player" class="text-sm">
                You have a seat. Waiting for the others…
            </p>
        </section>

        <!-- running match -->
        <section
            v-else-if="openMatch"
            class="flex flex-col gap-3 rounded-xl border p-4"
        >
            <p>
                A {{ openMatch.player_count }}-player
                {{
                    openMatch.mode === 'pass_and_play'
                        ? 'pass & play'
                        : 'online'
                }}
                match is in progress.
            </p>
            <Button as-child class="self-start">
                <Link :href="showMatch(openMatch.id)">
                    {{ openMatch.is_player ? 'Open the board' : 'Watch' }}
                </Link>
            </Button>
        </section>

        <!-- creator can end an open match (waiting or running) -->
        <Form
            v-if="openMatch?.is_creator"
            v-slot="{ errors, processing }"
            v-bind="abandonMatch.form(openMatch.id)"
            :on-before="confirmEnd"
        >
            <Button
                type="submit"
                variant="outline"
                class="text-[var(--danger-text)]"
                :disabled="processing"
            >
                End this match
            </Button>
            <InputError :message="errors.match" />
        </Form>

        <!-- free: start a match -->
        <template v-if="!openMatch">
            <section class="flex flex-col gap-4 rounded-xl border p-4">
                <div>
                    <h2 class="font-medium">Online</h2>
                    <p class="text-sm text-muted-foreground">
                        Each player on their own device.
                        {{ game.turn_seconds }} seconds per move.
                    </p>
                </div>
                <Form
                    v-slot="{ errors, processing }"
                    v-bind="startMatch.form(game.slug)"
                    class="flex flex-col gap-3"
                >
                    <input type="hidden" name="mode" value="online" />
                    <fieldset class="grid grid-cols-3 gap-2">
                        <legend class="sr-only">
                            Number of players, online
                        </legend>
                        <Button
                            v-for="n in counts"
                            :key="n"
                            type="submit"
                            name="player_count"
                            :value="n"
                            size="lg"
                            :disabled="processing"
                            :aria-label="`Online, ${n} players`"
                        >
                            {{ n }} players
                        </Button>
                    </fieldset>
                    <InputError
                        :message="
                            errors.match ?? errors.player_count ?? errors.mode
                        "
                    />
                </Form>
            </section>

            <section class="flex flex-col gap-4 rounded-xl border p-4">
                <div>
                    <h2 class="font-medium">Pass &amp; play</h2>
                    <p class="text-sm text-muted-foreground">
                        Everyone plays on this device, taking turns. No timer.
                    </p>
                </div>
                <Form
                    v-slot="{ errors, processing }"
                    v-bind="startMatch.form(game.slug)"
                    class="flex flex-col gap-3"
                >
                    <input type="hidden" name="mode" value="pass_and_play" />
                    <fieldset class="grid grid-cols-3 gap-2">
                        <legend class="sr-only">
                            Number of players, pass and play
                        </legend>
                        <Button
                            v-for="n in counts"
                            :key="n"
                            type="submit"
                            name="player_count"
                            :value="n"
                            variant="outline"
                            size="lg"
                            :disabled="processing"
                            :aria-label="`Pass and play, ${n} players`"
                        >
                            {{ n }} players
                        </Button>
                    </fieldset>
                    <InputError
                        :message="
                            errors.match ?? errors.player_count ?? errors.mode
                        "
                    />
                </Form>
            </section>
        </template>
    </div>
</template>
