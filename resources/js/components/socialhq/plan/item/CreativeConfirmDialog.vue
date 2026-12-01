<script setup lang="ts">
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';

/**
 * Asks before a step on the creative that can't be taken back by a click:
 * removing a file from the open round, or reopening an approved creative.
 */
defineProps<{
    open: boolean;
    title: string;
    description: string;
    confirmLabel: string;
    destructive?: boolean;
    processing?: boolean;
}>();

const emit = defineEmits<{
    'update:open': [open: boolean];
    confirm: [];
}>();

const onOpenChange = (open: boolean): void => {
    emit('update:open', open);
};

const confirm = (): void => {
    emit('confirm');
};
</script>

<template>
    <AlertDialog :open="open" @update:open="onOpenChange">
        <AlertDialogContent
            class="sm:max-w-md"
            data-testid="item-creative-confirm"
        >
            <AlertDialogHeader>
                <AlertDialogTitle>{{ title }}</AlertDialogTitle>
                <AlertDialogDescription>{{
                    description
                }}</AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
                <AlertDialogCancel
                    :disabled="processing"
                    data-testid="item-creative-confirm-cancel"
                >
                    {{ $t('socialhq_production.review.cancel') }}
                </AlertDialogCancel>
                <Button
                    :variant="destructive ? 'destructive' : 'default'"
                    :loading="processing"
                    data-testid="item-creative-confirm-button"
                    @click="confirm"
                >
                    {{ confirmLabel }}
                </Button>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
