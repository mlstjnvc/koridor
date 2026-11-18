<script setup lang="ts">
import { computed, ref } from 'vue';
import {
    BOARD_SIZE,
    CELL,
    squareAt,
    squareCenter,
    squareOrigin,
    wallAt,
    wallRect,
} from '@/lib/game/geometry';
import type { ArrowKey } from '@/lib/game/geometry';
import { SIDES } from '@/lib/game/sides';
import type { GameState, Side } from '@/types/game';

export type BoardMode = 'move' | 'wall';

const props = defineProps<{
    state: GameState;
    /** Squares the player on turn may move to (highlighted only when interactive in move mode). */
    legalTargets: string[];
    interactive: boolean;
    mode: BoardMode;
    /** Wall being previewed before confirmation. */
    preview: { wall: string; legal: boolean } | null;
}>();

const emit = defineEmits<{
    square: [square: string];
    wall: [wall: string];
    /** Keyboard wall placement (Wall mode): move the preview, rotate, place, cancel. */
    nudge: [key: ArrowKey];
    rotate: [];
    place: [];
    cancel: [];
}>();

/** In Wall mode the board itself takes keyboard focus (pawn targets are focusable on their own). */
const keyboardWalls = computed(
    () => props.interactive && props.mode === 'wall',
);

function onKey(event: KeyboardEvent) {
    if (!keyboardWalls.value) {
        return;
    }
    const key = event.key;
    if (
        key === 'ArrowUp' ||
        key === 'ArrowDown' ||
        key === 'ArrowLeft' ||
        key === 'ArrowRight'
    ) {
        emit('nudge', key);
    } else if (key === 'r' || key === 'R') {
        emit('rotate');
    } else if (key === 'Enter' || key === ' ') {
        emit('place');
    } else if (key === 'Escape') {
        emit('cancel');
    } else {
        return;
    }
    event.preventDefault();
}

/** Room around the board for the coloured goal edges. */
const PAD = 3;
const viewBox = `${-PAD} ${-PAD} ${BOARD_SIZE + 2 * PAD} ${BOARD_SIZE + 2 * PAD}`;

const svg = ref<SVGSVGElement | null>(null);
const hoverWall = ref<string | null>(null);

const squares = computed(() =>
    'abcdefghi'
        .split('')
        .flatMap((f) => [1, 2, 3, 4, 5, 6, 7, 8, 9].map((r) => `${f}${r}`)),
);

const targets = computed(() =>
    props.interactive && props.mode === 'move' ? props.legalTargets : [],
);

const pawns = computed(() =>
    props.state.players.map((side) => ({
        side,
        square: props.state.pawns[side] as string,
        current:
            props.state.status === 'playing' && side === props.state.current,
    })),
);

/** Each seat's goal edge, drawn as a strip in that seat's colour. */
const goalEdges = computed(() => {
    const t = 1.6;
    const edge: Record<
        Side,
        { x: number; y: number; width: number; height: number }
    > = {
        south: { x: 0, y: -PAD + 0.4, width: BOARD_SIZE, height: t }, // aims at the top
        north: {
            x: 0,
            y: BOARD_SIZE + PAD - 0.4 - t,
            width: BOARD_SIZE,
            height: t,
        },
        west: {
            x: BOARD_SIZE + PAD - 0.4 - t,
            y: 0,
            width: t,
            height: BOARD_SIZE,
        },
        east: { x: -PAD + 0.4, y: 0, width: t, height: BOARD_SIZE },
    };

    return props.state.players.map((side) => ({ side, ...edge[side] }));
});

function toBoard(
    event: MouseEvent | PointerEvent,
): { x: number; y: number } | null {
    const el = svg.value;
    const ctm = el?.getScreenCTM();
    if (!el || !ctm) {
        return null;
    }
    const p = new DOMPoint(event.clientX, event.clientY).matrixTransform(
        ctm.inverse(),
    );

    return { x: p.x, y: p.y };
}

function onClick(event: MouseEvent) {
    if (!props.interactive) {
        return;
    }
    const p = toBoard(event);
    if (!p) {
        return;
    }

    if (props.mode === 'wall') {
        const wall = wallAt(p.x, p.y);
        if (wall) {
            emit('wall', wall);
        }

        return;
    }

    const square = squareAt(p.x, p.y);
    if (square && props.legalTargets.includes(square)) {
        emit('square', square);
    }
}

/** Mouse users get a live wall preview while hovering; touch users tap. */
function onPointerMove(event: PointerEvent) {
    if (
        !props.interactive ||
        props.mode !== 'wall' ||
        event.pointerType !== 'mouse'
    ) {
        hoverWall.value = null;

        return;
    }
    const p = toBoard(event);
    hoverWall.value = p ? wallAt(p.x, p.y) : null;
}

const ghost = computed(() => {
    if (props.preview) {
        return {
            rect: wallRect(props.preview.wall),
            legal: props.preview.legal,
            solid: true,
        };
    }
    if (hoverWall.value) {
        return { rect: wallRect(hoverWall.value), legal: true, solid: false };
    }

    return null;
});

function onKeyTarget(square: string) {
    emit('square', square);
}
</script>

<template>
    <svg
        ref="svg"
        :viewBox="viewBox"
        class="block h-auto w-full touch-manipulation outline-none select-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
        :class="interactive ? 'cursor-pointer' : 'cursor-default'"
        role="group"
        :tabindex="keyboardWalls ? 0 : undefined"
        :aria-label="
            keyboardWalls
                ? `Board. Place a wall: arrow keys move it, R rotates, Enter places, Escape cancels.${preview ? ` Wall at ${preview.wall}${preview.legal ? '' : ', not allowed there'}.` : ''}`
                : `Board, ${SIDES[state.current].label} to move`
        "
        @keydown="onKey"
        @click="onClick"
        @pointermove="onPointerMove"
        @pointerleave="hoverWall = null"
    >
        <rect
            :x="-PAD"
            :y="-PAD"
            :width="BOARD_SIZE + 2 * PAD"
            :height="BOARD_SIZE + 2 * PAD"
            rx="2"
            fill="var(--board-frame)"
        />

        <rect
            v-for="edge in goalEdges"
            :key="`goal-${edge.side}`"
            :x="edge.x"
            :y="edge.y"
            :width="edge.width"
            :height="edge.height"
            rx="0.8"
            :fill="SIDES[edge.side].color"
            opacity="0.9"
        />

        <rect
            :width="BOARD_SIZE"
            :height="BOARD_SIZE"
            fill="var(--board-groove)"
        />

        <rect
            v-for="sq in squares"
            :key="sq"
            :x="squareOrigin(sq).x"
            :y="squareOrigin(sq).y"
            :width="CELL"
            :height="CELL"
            rx="1.2"
            fill="var(--board-cell)"
        />

        <!-- legal targets: also focusable for keyboard play -->
        <circle
            v-for="sq in targets"
            :key="`t-${sq}`"
            :cx="squareCenter(sq).x"
            :cy="squareCenter(sq).y"
            r="1.8"
            fill="var(--board-target)"
            tabindex="0"
            role="button"
            :aria-label="`Move to ${sq}`"
            class="outline-none focus-visible:[stroke:var(--foreground)] focus-visible:stroke-[0.6]"
            @keydown.enter.prevent="onKeyTarget(sq)"
            @keydown.space.prevent="onKeyTarget(sq)"
        />

        <rect
            v-for="w in state.walls"
            :key="`w-${w}`"
            v-bind="wallRect(w)"
            rx="0.6"
            fill="var(--board-wall)"
        />

        <rect
            v-if="ghost"
            v-bind="ghost.rect"
            rx="0.6"
            :fill="ghost.legal ? 'var(--board-wall)' : 'var(--danger-text)'"
            :opacity="ghost.solid ? 0.75 : 0.4"
            class="pointer-events-none"
            :class="{ 'animate-pulse': ghost.solid }"
        />

        <g
            v-for="pawn in pawns"
            :key="`p-${pawn.side}`"
            class="pointer-events-none"
        >
            <circle
                v-if="pawn.current"
                :cx="squareCenter(pawn.square).x"
                :cy="squareCenter(pawn.square).y"
                r="4.6"
                fill="none"
                :stroke="SIDES[pawn.side].color"
                stroke-width="0.6"
                class="animate-pulse"
            />
            <circle
                :cx="squareCenter(pawn.square).x"
                :cy="squareCenter(pawn.square).y"
                r="3.4"
                :fill="SIDES[pawn.side].color"
                stroke="var(--board-frame)"
                stroke-width="0.4"
            >
                <title>{{ SIDES[pawn.side].label }} on {{ pawn.square }}</title>
            </circle>
        </g>
    </svg>
</template>
