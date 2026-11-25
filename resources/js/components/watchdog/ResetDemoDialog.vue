<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { RotateCcw } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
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
import { Spinner } from '@/components/ui/spinner';
import { reset } from '@/routes/demo';

const open = ref(false);
const processing = ref(false);

function confirmReset(): void {
    router.post(
        reset().url,
        {},
        {
            onStart: () => (processing.value = true),
            onFinish: () => {
                processing.value = false;
                open.value = false;
            },
        },
    );
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogTrigger as-child>
            <Button variant="ghost" class="text-muted-foreground">
                <RotateCcw />
                Reset demo
            </Button>
        </DialogTrigger>
        <DialogContent>
            <DialogHeader>
                <DialogTitle>Reset the demo data?</DialogTitle>
                <DialogDescription>
                    This deletes all issues, decisions and the activity log, and
                    reloads the 20-property demo portfolio. Your login is kept.
                </DialogDescription>
            </DialogHeader>
            <DialogFooter class="gap-2">
                <DialogClose as-child>
                    <Button variant="outline" :disabled="processing"
                        >Cancel</Button
                    >
                </DialogClose>
                <Button :disabled="processing" @click="confirmReset">
                    <Spinner v-if="processing" />
                    Reset demo data
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
