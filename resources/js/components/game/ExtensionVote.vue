<script setup lang="ts">
import { Check, Clock, X } from '@lucide/vue';
import { computed } from 'vue';
import TurnTimer from '@/components/game/TurnTimer.vue';
import { Button } from '@/components/ui/button';
import { SIDES } from '@/lib/game/sides';
import type { MatchData, Side, VoteDecision } from '@/types/game';

const props = defineProps<{
    extension: NonNullable<MatchData['extension']>;
    /** Sides this viewer plays. */
    controls: Side[];
    offset: number;
    busy: boolean;
}>();

const emit = defineEmits<{ vote: [decision: VoteDecision] }>();

const timedOut = computed(() => SIDES[props.extension.side].label);
const isTimedOut = computed(() =>
    props.controls.includes(props.extension.side),
);
/** This viewer's ballot, if they are a voter. */
const mine = computed(() =>
    props.extension.votes.find((v) => props.controls.includes(v.side)),
);
</script>

<template>
    <section
        class="flex flex-col gap-3 rounded-xl border p-4"
        aria-labelledby="extension-vote-title"
    >
        <h2 id="extension-vote-title" class="font-medium">
            {{
                isTimedOut
                    ? 'You ran out of time'
                    : `${timedOut} ran out of time`
            }}
        </h2>

        <p v-if="mine && mine.decision === null" class="text-sm">
            Give {{ timedOut }} extra time to finish this move? If anyone
            declines, the turn passes to the next player.
        </p>
        <p v-else class="text-sm text-muted-foreground">
            The other players are voting on extra time for
            {{ isTimedOut ? 'you' : timedOut }}.
        </p>

        <TurnTimer
            v-if="extension.deadline"
            :deadline="extension.deadline"
            :offset="offset"
            :total-seconds="extension.seconds"
            owner="Vote"
        />
        <p class="text-xs text-muted-foreground">
            No answer by the end counts as a yes.
        </p>

        <ul class="flex flex-wrap gap-2" aria-label="Votes">
            <li
                v-for="v in extension.votes"
                :key="v.side"
                class="flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs"
            >
                <span
                    class="size-2.5 rounded-full"
                    :style="{ background: SIDES[v.side].color }"
                    aria-hidden="true"
                />
                {{ SIDES[v.side].label }}:
                <Check
                    v-if="v.decision === 'approve'"
                    class="size-3.5"
                    aria-label="yes"
                />
                <X
                    v-else-if="v.decision === 'decline'"
                    class="size-3.5"
                    aria-label="no"
                />
                <Clock v-else class="size-3.5" aria-label="waiting" />
            </li>
        </ul>

        <div
            v-if="mine && mine.decision === null"
            class="grid grid-cols-2 gap-2"
        >
            <Button :disabled="busy" @click="emit('vote', 'approve')">
                <Check /> Give more time
            </Button>
            <Button
                variant="outline"
                :disabled="busy"
                @click="emit('vote', 'decline')"
            >
                <X /> Pass the turn
            </Button>
        </div>
        <p v-else-if="mine" class="text-sm font-medium">
            You voted {{ mine.decision === 'approve' ? 'yes' : 'no' }}.
        </p>
    </section>
</template>
