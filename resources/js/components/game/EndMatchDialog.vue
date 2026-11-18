<script setup lang="ts">
import { Form } from '@inertiajs/vue3';
import { ref } from 'vue';
import type { HTMLAttributes } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import type { ButtonVariants } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { abandon as abandonMatch } from '@/routes/matches';

/** "End this match" button + confirmation modal. Only the match creator is shown this. */
const props = defineProps<{
    matchId: number;
    /** Look of the button that opens the modal. */
    variant?: ButtonVariants['variant'];
    size?: ButtonVariants['size'];
    class?: HTMLAttributes['class'];
}>();

const open = ref(false);
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <Button
                :variant="props.variant ?? 'outline'"
                :size="props.size"
                :class="['text-[var(--danger-text)]', props.class]"
            >
                End this match
            </Button>
        </DialogTrigger>

        <DialogContent>
            <Form
                v-slot="{ errors, processing }"
                v-bind="abandonMatch.form(matchId)"
                class="space-y-6"
                @success="open = false"
            >
                <DialogHeader class="space-y-3">
                    <DialogTitle>End this match?</DialogTitle>
                    <DialogDescription>
                        The match ends for every player, with no winner. It
                        can’t be resumed, but a new match can start right away.
                    </DialogDescription>
                </DialogHeader>

                <InputError :message="errors.match" />

                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button variant="secondary">Keep playing</Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        variant="destructive"
                        :disabled="processing"
                    >
                        End match
                    </Button>
                </DialogFooter>
            </Form>
        </DialogContent>
    </Dialog>
</template>
