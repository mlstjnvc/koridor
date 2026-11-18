<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Check, Footprints, RotateCw, Square, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import Board from '@/components/game/Board.vue';
import ExtensionVote from '@/components/game/ExtensionVote.vue';
import type { BoardMode } from '@/components/game/Board.vue';
import PlayerPanel from '@/components/game/PlayerPanel.vue';
import TurnTimer from '@/components/game/TurnTimer.vue';
import { Button } from '@/components/ui/button';
import { useMatchSync } from '@/composables/useMatchSync';
import { MoveError, castVote, fetchMatch, submitMove } from '@/lib/game/api';
import { clockOffset } from '@/lib/game/clock';
import { nudgeWall, rotateWall } from '@/lib/game/geometry';
import { SIDES } from '@/lib/game/sides';
import { newer } from '@/lib/game/sync';
import { show as showGame } from '@/routes/games';
import { abandon as abandonMatch } from '@/routes/matches';
import type {
    GameSummary,
    MatchData,
    MoveBody,
    Side,
    VoteDecision,
} from '@/types/game';

const props = defineProps<{
    match: { data: MatchData };
    game: GameSummary;
    /** Sides this viewer may play (all of them in pass-and-play). */
    controls: Side[];
    /** The creator may end the match for everyone. */
    isCreator: boolean;
}>();

defineOptions({
    layout: (props: { game: GameSummary }) => ({
        breadcrumbs: [
            { title: props.game.name, href: showGame(props.game.slug) },
        ],
    }),
});

const match = ref<MatchData>(props.match.data);
const mode = ref<BoardMode>('move');
const preview = ref<string | null>(null);
const busy = ref(false);

// Inertia reloads (e.g. navigating back) replace the prop.
watch(
    () => props.match.data,
    (fresh) => (match.value = fresh),
);

// Live updates from the other players (Reverb), plus resync after reconnects.
const { status: connection } = useMatchSync(match, (fresh) => {
    preview.value = null; // the board changed under a pending wall preview
    for (const side of fresh.passed ?? []) {
        toast.info(`${SIDES[side].label} has no legal move and passes.`);
    }
});
const offline = computed(() =>
    ['reconnecting', 'disconnected', 'failed'].includes(connection.value),
);

const state = computed(() => match.value.state!);
const legal = computed(() => match.value.legal ?? { pawn: [], walls: [] });
const finished = computed(() => match.value.status === 'finished');
const current = computed(() => state.value.current);
const myTurn = computed(
    () =>
        !finished.value &&
        ['playing', 'extended_turn'].includes(match.value.status) &&
        props.controls.includes(current.value),
);
const wallsLeft = computed(() => state.value.walls_left[current.value] ?? 0);
const previewLegal = computed(
    () => preview.value !== null && legal.value.walls.includes(preview.value),
);

const headline = computed(() => {
    if (finished.value) {
        switch (match.value.end_reason) {
            case 'abandoned':
                return 'Match ended by its creator';
            case 'inactive':
                return 'Match ended after inactivity';
            default:
                return match.value.winner
                    ? `${SIDES[match.value.winner].label} wins!`
                    : 'Match over';
        }
    }

    const who = SIDES[current.value].label;

    if (match.value.status === 'awaiting_extension') {
        return props.controls.includes(current.value)
            ? 'Your time is up'
            : `Time’s up for ${who}`;
    }

    if (match.value.mode === 'pass_and_play') {
        return `${who} to move`;
    }

    return myTurn.value ? 'Your move' : `${who} to move`;
});

/** Pass-and-play reminder shown under the headline (kept out of it so it never truncates). */
const subline = computed(() => {
    if (match.value.status === 'awaiting_extension') {
        return 'The other players are voting on extra time…';
    }
    if (match.value.status === 'extended_turn') {
        return 'Extra time granted — no time limit this turn';
    }

    return match.value.mode === 'pass_and_play' && !finished.value
        ? `Pass the device to ${SIDES[current.value].label}`
        : null;
});

// Server clock offset, refreshed with every payload (initial props, broadcasts, move responses).
const clockOffsetMs = ref(0);
watch(
    match,
    (m) => (clockOffsetMs.value = clockOffset(m.server_time, Date.now())),
    { immediate: true },
);
const timerOwner = computed(() =>
    props.controls.includes(current.value)
        ? 'Your'
        : `${SIDES[current.value].label}’s`,
);

/** Returning false from onBefore cancels the Inertia visit. */
function confirmEnd(): boolean {
    return window.confirm('End this match for everyone? It cannot be resumed.');
}

function setMode(next: BoardMode) {
    mode.value = next;
    preview.value = null;
}

async function send(move: MoveBody) {
    if (busy.value) {
        return; // ignore double taps while a move is in flight
    }
    busy.value = true;

    try {
        const updated = await submitMove(
            match.value.id,
            move,
            match.value.version,
        );
        match.value = updated;
        preview.value = null;
        mode.value = 'move';

        for (const side of updated.passed ?? []) {
            toast.info(`${SIDES[side].label} has no legal move and passes.`);
        }
    } catch (error) {
        if (error instanceof MoveError) {
            toast.error(error.message);
            if (error.isConflict) {
                match.value = await fetchMatch(match.value.id).catch(
                    () => match.value,
                );
            }
        } else {
            toast.error('Connection problem. Please try again.');
        }
    } finally {
        busy.value = false;
    }
}

async function onVote(decision: VoteDecision) {
    if (busy.value) {
        return;
    }
    busy.value = true;
    try {
        const updated = await castVote(match.value.id, decision);
        const fresh = newer(match.value, updated);
        if (fresh) {
            match.value = fresh;
        }
    } catch (error) {
        toast.error(
            error instanceof MoveError
                ? error.message
                : 'Connection problem. Please try again.',
        );
        match.value = await fetchMatch(match.value.id).catch(() => match.value);
    } finally {
        busy.value = false;
    }
}

function onSquare(square: string) {
    void send({ type: 'pawn', to: square });
}

function onWall(wall: string) {
    // Tapping the previewed wall again places it (if legal); otherwise move the preview.
    if (wall === preview.value && previewLegal.value) {
        placeWall();

        return;
    }
    preview.value = wall;
}

function placeWall() {
    if (preview.value && previewLegal.value) {
        void send({ type: 'wall', wall: preview.value });
    }
}

function rotate() {
    if (preview.value) {
        preview.value = rotateWall(preview.value);
    }
}
</script>

<template>
    <Head :title="game.name" />

    <div class="mx-auto flex w-full max-w-xl flex-col gap-3 p-4">
        <header class="flex items-center justify-between gap-3">
            <div class="flex min-w-0 items-center gap-2">
                <span
                    class="size-3.5 shrink-0 rounded-full"
                    :style="{
                        background:
                            SIDES[
                                finished && match.winner
                                    ? match.winner
                                    : current
                            ].color,
                    }"
                    aria-hidden="true"
                />
                <div class="min-w-0">
                    <h1
                        class="truncate text-lg leading-tight font-semibold"
                        aria-live="polite"
                    >
                        {{ headline }}
                    </h1>
                    <p v-if="subline" class="text-xs text-muted-foreground">
                        {{ subline }}
                    </p>
                </div>
            </div>
            <span class="shrink-0 text-xs text-muted-foreground">
                {{ match.mode === 'pass_and_play' ? 'Pass & play' : 'Online' }}
                · turn {{ state.turn }}
            </span>
        </header>

        <p
            v-if="offline"
            role="status"
            class="rounded-md bg-muted px-3 py-2 text-center text-sm text-muted-foreground"
        >
            Connection lost — reconnecting…
        </p>

        <TurnTimer
            v-if="match.status === 'playing' && match.turn_deadline_at"
            :key="`${match.id}-${state.turn}`"
            :deadline="match.turn_deadline_at"
            :offset="clockOffsetMs"
            :total-seconds="match.turn_seconds"
            :owner="timerOwner"
        />

        <PlayerPanel
            :state="state"
            :players="match.players"
            :mode="match.mode"
        />

        <!-- above the board: voters must not have to scroll during a 30 s vote -->
        <ExtensionVote
            v-if="match.extension"
            :extension="match.extension"
            :controls="controls"
            :offset="clockOffsetMs"
            :busy="busy"
            @vote="onVote"
        />

        <div class="relative">
            <Board
                :state="state"
                :legal-targets="legal.pawn"
                :interactive="myTurn && !busy"
                :mode="mode"
                :preview="
                    preview ? { wall: preview, legal: previewLegal } : null
                "
                @square="onSquare"
                @wall="onWall"
                @nudge="(key) => (preview = nudgeWall(preview ?? 'e5h', key))"
                @rotate="rotate"
                @place="placeWall"
                @cancel="preview = null"
            />

            <div
                v-if="finished"
                class="absolute inset-0 flex flex-col items-center justify-center gap-4 rounded-md bg-background/80 backdrop-blur-sm"
            >
                <p class="text-2xl font-bold">{{ headline }}</p>
                <Button as-child>
                    <Link :href="showGame(game.slug)"
                        >Back to {{ game.name }}</Link
                    >
                </Button>
            </div>
        </div>

        <!-- controls -->
        <div v-if="myTurn" class="flex flex-col gap-2">
            <div
                class="grid grid-cols-2 gap-2"
                role="radiogroup"
                aria-label="Action"
            >
                <Button
                    :variant="mode === 'move' ? 'default' : 'outline'"
                    role="radio"
                    :aria-checked="mode === 'move'"
                    @click="setMode('move')"
                >
                    <Footprints /> Move
                </Button>
                <Button
                    :variant="mode === 'wall' ? 'default' : 'outline'"
                    role="radio"
                    :aria-checked="mode === 'wall'"
                    :disabled="wallsLeft === 0"
                    @click="setMode('wall')"
                >
                    <Square /> Wall ({{ wallsLeft }} left)
                </Button>
            </div>

            <p
                v-if="mode === 'move'"
                class="text-center text-sm text-muted-foreground"
            >
                Tap a highlighted square to move.
            </p>

            <template v-else>
                <p
                    class="text-center text-sm"
                    :class="
                        preview && !previewLegal
                            ? 'text-[var(--danger-text)]'
                            : 'text-muted-foreground'
                    "
                >
                    {{
                        !preview
                            ? 'Tap the board where the wall should go.'
                            : previewLegal
                              ? 'Rotate or move it, then place it.'
                              : 'A wall can’t go there. Try another spot or rotate it.'
                    }}
                </p>
                <div class="grid grid-cols-3 gap-2">
                    <Button
                        variant="outline"
                        :disabled="!preview"
                        @click="rotate"
                    >
                        <RotateCw /> Rotate
                    </Button>
                    <Button
                        variant="outline"
                        :disabled="!preview"
                        @click="preview = null"
                    >
                        <X /> Cancel
                    </Button>
                    <Button
                        :disabled="!previewLegal || busy"
                        @click="placeWall"
                    >
                        <Check /> Place
                    </Button>
                </div>
            </template>
        </div>
        <p
            v-else-if="!finished && match.status !== 'awaiting_extension'"
            class="text-center text-sm text-muted-foreground"
        >
            Waiting for {{ SIDES[current].label }}…
        </p>

        <Form
            v-if="isCreator && !finished"
            v-slot="{ processing }"
            v-bind="abandonMatch.form(match.id)"
            :on-before="confirmEnd"
            class="mt-4 self-center"
        >
            <Button
                type="submit"
                variant="ghost"
                size="sm"
                class="text-[var(--danger-text)]"
                :disabled="processing"
            >
                End this match
            </Button>
        </Form>
    </div>
</template>
