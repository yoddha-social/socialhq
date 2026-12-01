<script setup lang="ts">
import { IconInfoCircle } from '@tabler/icons-vue';

import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';

/**
 * An explanation behind a small (i) button that opens on click, tap, Enter
 * or Space, so keyboard and touch reach it too, never on hover only (roles
 * audit UX-12, L15).
 */
defineProps<{
    /** What the button says to a screen reader ("What “Write posts” does"). */
    label: string;
    text: string;
    testId?: string;
}>();
</script>

<template>
    <Popover>
        <PopoverTrigger as-child>
            <button
                type="button"
                class="inline-flex size-5 shrink-0 items-center justify-center rounded-full text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :aria-label="label"
                :data-testid="testId"
            >
                <IconInfoCircle class="size-3.5" aria-hidden="true" />
            </button>
        </PopoverTrigger>
        <PopoverContent
            class="w-64 p-3 text-[13px] leading-snug"
            :data-testid="testId ? `${testId}-text` : undefined"
        >
            {{ text }}
        </PopoverContent>
    </Popover>
</template>
