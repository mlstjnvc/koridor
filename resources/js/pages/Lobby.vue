<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import { ChevronRight } from '@lucide/vue';
import { lobby } from '@/routes';
import { show as showGame } from '@/routes/games';
import type { OpenMatchSummary } from '@/types/game';

defineProps<{
    games: {
        name: string;
        slug: string;
        open_match: OpenMatchSummary | null;
    }[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Lobby', href: lobby() }] },
});

// Live: reload the list whenever a match opens, fills, starts or ends.
useEcho('lobby', '.lobby.updated', () => router.reload({ only: ['games'] }));

function describe(m: OpenMatchSummary | null): string {
    if (!m) {
        return 'Free — start a match';
    }
    if (m.mode === 'pass_and_play') {
        return `Pass & play in progress (${m.player_count} players)`;
    }
    if (m.status === 'waiting') {
        return `Waiting for players · ${m.seats_taken}/${m.player_count} seats taken`;
    }

    return `Online match in progress (${m.player_count} players)`;
}
</script>

<template>
    <Head title="Lobby" />

    <div class="mx-auto flex w-full max-w-xl flex-col gap-4 p-4">
        <h1 class="text-2xl font-semibold">Lobby</h1>

        <p v-if="games.length === 0" class="text-muted-foreground">
            No games are open right now.
        </p>

        <ul class="flex flex-col gap-3">
            <li v-for="game in games" :key="game.slug">
                <Link
                    :href="showGame(game.slug)"
                    class="flex items-center gap-3 rounded-xl border p-4 transition-colors hover:bg-muted focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none"
                >
                    <div class="min-w-0 flex-1">
                        <p class="truncate font-medium">{{ game.name }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ describe(game.open_match) }}
                        </p>
                        <p
                            v-if="game.open_match?.can_join"
                            class="mt-1 text-sm font-medium text-[var(--side-west)]"
                        >
                            A seat is free — join in
                        </p>
                        <p
                            v-else-if="game.open_match?.is_player"
                            class="mt-1 text-sm font-medium"
                        >
                            You are playing
                        </p>
                    </div>
                    <ChevronRight
                        class="size-5 shrink-0 text-muted-foreground"
                    />
                </Link>
            </li>
        </ul>
    </div>
</template>
