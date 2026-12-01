<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { IconLayoutCards } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import LabelBadge from '@/components/labels/LabelBadge.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { isImage, isVideo } from '@/lib/mediaType';
import type { Idea, IdeaLabel, IdeaStage } from '@/types/idea';

/**
 * Social HQ (roles audit BE-11): an idea as someone whose role can't write
 * posts reads it. Every member reads the ideas board; only people who write
 * posts open the editor (IdeaEditorDialog).
 */
const props = defineProps<{
    idea: Idea;
    stages: IdeaStage[];
    labels: IdeaLabel[];
    closeUrl: string;
}>();

const open = ref(true);

const stage = computed(
    () =>
        props.stages.find((item) => item.id === props.idea.idea_stage_id) ??
        null,
);

const ideaLabels = computed(() =>
    props.labels.filter((label) => props.idea.label_ids.includes(label.id)),
);

const visuals = computed(() =>
    (props.idea.media ?? []).filter((item) => isImage(item) || isVideo(item)),
);

const close = (): void => {
    open.value = false;
    router.visit(props.closeUrl, {
        preserveState: true,
        preserveScroll: true,
        only: ['editor'],
    });
};

const onOpenChange = (value: boolean): void => {
    if (!value) {
        close();
    }
};
</script>

<template>
    <Dialog :open="open" @update:open="onOpenChange">
        <DialogContent
            class="flex max-h-[min(850px,calc(100dvh-3rem))] flex-col gap-4 sm:max-w-[632px]"
            data-testid="idea-read"
        >
            <div class="flex flex-wrap items-center gap-2 pe-8">
                <DialogTitle>{{ $t('socialhq.ideas.read_title') }}</DialogTitle>
                <span
                    v-if="stage"
                    class="inline-flex items-center gap-1 rounded-md bg-muted px-2 py-0.5 text-xs text-muted-foreground"
                    data-testid="idea-read-stage"
                >
                    <IconLayoutCards class="size-3.5" />
                    {{ stage.name }}
                </span>
            </div>
            <DialogDescription>
                {{ $t('socialhq.ideas.read_only') }}
            </DialogDescription>

            <div class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto">
                <h3
                    class="text-lg font-semibold break-words text-foreground"
                    data-testid="idea-read-title"
                >
                    {{ idea.title || $t('socialhq.ideas.untitled') }}
                </h3>
                <p
                    v-if="idea.body"
                    class="text-sm break-words whitespace-pre-line text-foreground"
                    data-testid="idea-read-body"
                >
                    {{ idea.body }}
                </p>
                <div
                    v-if="visuals.length"
                    class="grid grid-cols-2 gap-2 sm:grid-cols-3"
                >
                    <template v-for="item in visuals" :key="item.id">
                        <img
                            v-if="isImage(item)"
                            :src="item.url"
                            :alt="item.meta?.alt_text ?? ''"
                            class="aspect-square w-full rounded-md object-cover"
                        />
                        <video
                            v-else
                            :src="item.url"
                            class="aspect-square w-full rounded-md object-cover"
                            controls
                            preload="metadata"
                        />
                    </template>
                </div>
                <div v-if="ideaLabels.length" class="flex flex-wrap gap-1">
                    <LabelBadge
                        v-for="label in ideaLabels"
                        :key="label.id"
                        :label="label"
                    />
                </div>
            </div>

            <DialogFooter>
                <Button
                    type="button"
                    variant="outline"
                    data-testid="idea-read-close"
                    @click="close"
                >
                    {{ $t('common.close') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
