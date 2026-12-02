<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import {
    IconCheck,
    IconDownload,
    IconFileTypePdf,
    IconMessageReport,
    IconPhoto,
    IconRefresh,
    IconSend,
    IconSparkles,
    IconTrash,
    IconUpload,
} from '@tabler/icons-vue';
import { trans, transChoice } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

import AiGraphicDialog from '@/components/socialhq/AiGraphicDialog.vue';
import { useAiGraphicsOffer } from '@/components/socialhq/aiGraphics';
import AiMissingTooltip from '@/components/socialhq/AiMissingTooltip.vue';
import CreativeConfirmDialog from '@/components/socialhq/plan/item/CreativeConfirmDialog.vue';
import ReviewDecisionDialog from '@/components/socialhq/plan/item/ReviewDecisionDialog.vue';
import type {
    BriefDetail,
    BriefFileRow,
    PlanItemPageAbilities,
} from '@/components/socialhq/plan/item/types';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { trackUnsavedWork } from '@/composables/useUnsavedWorkGuard';
import date from '@/date';
import { extractErrorMessage } from '@/lib/httpError';
import { acceptAttribute } from '@/lib/mediaType';
import { image as aiGraphicImage } from '@/routes/socialhq/ai-graphics';
import {
    approve as approveCreative,
    reopen as reopenCreative,
    requestChanges as requestCreativeChanges,
    submit as submitCreative,
} from '@/routes/socialhq/plan/items/brief';
import {
    destroy as destroyFile,
    store as storeFile,
} from '@/routes/socialhq/plan/items/brief/files';

const props = defineProps<{
    itemId: number;
    brief: BriefDetail;
    abilities: PlanItemPageAbilities;
}>();

const rounds = computed(() => props.brief.rounds ?? []);
const currentRound = computed(() => props.brief.current_round ?? 0);
const acceptsUploads = computed(() => props.brief.accepts_uploads ?? false);
const nextRound = computed(() =>
    Math.max(1, props.brief.next_round ?? currentRound.value),
);
const canSubmit = computed(() => props.brief.can_submit ?? false);
/** Files of this round can still be removed: it hasn't gone for review. */
const openRound = computed(() => props.brief.open_round ?? null);

const fileInput = ref<HTMLInputElement | null>(null);
const note = ref('');
trackUnsavedWork(() => note.value.trim() !== '');
const uploadingName = ref<string | null>(null);
const accept = acceptAttribute();

const formatSize = (bytes: number): string =>
    bytes >= 1024 * 1024
        ? `${(bytes / (1024 * 1024)).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;

const pickFiles = (): void => {
    fileInput.value?.click();
};

/**
 * 'stop' means the server or the network refused the request itself (rate
 * limit, file over the size limit, outage), so the next files would fail too.
 */
type UploadResult = 'uploaded' | 'failed' | 'stop';

const uploadFailedMessage = (file: File, status?: number): string => {
    if (status === 429) {
        return trans('socialhq_production.creative.upload_rate_limited');
    }

    if (status === 413) {
        return trans('socialhq_production.creative.upload_too_large', {
            name: file.name,
        });
    }

    return trans('socialhq_production.creative.upload_failed', {
        name: file.name,
    });
};

// Settles in onFinish, which runs after every outcome (success, validation
// error, HTTP error, network error, cancel), so the upload loop never hangs.
const uploadOne = (
    file: File,
    fileNote: string = note.value,
): Promise<UploadResult> =>
    new Promise((resolve) => {
        let result: UploadResult = 'failed';

        router.post(
            storeFile.url(props.itemId),
            { file, note: fileNote },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => {
                    result = 'uploaded';
                },
                onError: (errors) => {
                    toast.error(errors.file ?? uploadFailedMessage(file));
                },
                onHttpException: (response) => {
                    toast.error(
                        extractErrorMessage({ response }) ??
                            uploadFailedMessage(file, response.status),
                    );
                    result = response.status === 413 ? 'failed' : 'stop';

                    return false;
                },
                onNetworkError: () => {
                    toast.error(uploadFailedMessage(file));
                    result = 'stop';

                    return false;
                },
                onFinish: () => resolve(result),
            },
        );
    });

// One toast for the whole pick, not one per file.
const toastUploaded = (count: number): void => {
    toast.success(
        transChoice('socialhq_production.flash.files_uploaded', count, {
            count: String(count),
        }),
    );
};

const onFilesChosen = async (event: Event): Promise<void> => {
    const input = event.target as HTMLInputElement;
    const files = Array.from(input.files ?? []);
    input.value = '';

    let uploaded = 0;

    for (const file of files) {
        uploadingName.value = file.name;

        const result = await uploadOne(file);

        if (result === 'uploaded') {
            uploaded++;
        } else if (result === 'stop') {
            break;
        }
    }

    uploadingName.value = null;

    if (uploaded > 0) {
        note.value = '';
        toastUploaded(uploaded);
    }
};

// "Generate with AI": shows while the company has some AI; when that AI
// can't make graphics it stays, can't be used, and says what's missing.
const { shown: aiGraphicsShown, missingKey: aiGraphicsMissingKey } =
    useAiGraphicsOffer();
const aiGraphicOpen = ref(false);

/** The note's limit (StoreBriefFileRequest), in characters. */
const NOTE_MAX = 500;

const AI_GRAPHIC_EXTENSIONS: Record<string, string> = {
    'image/jpeg': 'jpg',
    'image/png': 'png',
    'image/webp': 'webp',
};

const openAiGraphic = (): void => {
    if (aiGraphicsMissingKey.value) {
        toast.error(trans(aiGraphicsMissingKey.value));

        return;
    }

    aiGraphicOpen.value = true;
};

/** The note an AI graphic carries when the person wrote none: it was made with AI, and from what. */
const aiGraphicNote = (prompt: string): string => {
    const text = trans('socialhq_production.creative.ai_note', { prompt });
    const characters = Array.from(text);

    return characters.length > NOTE_MAX
        ? `${characters.slice(0, NOTE_MAX - 1).join('')}…`
        : text;
};

/**
 * A finished AI graphic becomes a file of this round, like an upload: its
 * bytes are read from the person's own graphic, then sent with the note.
 */
const uploadAiGraphic = async ({
    importId,
    prompt,
}: {
    importId: string;
    prompt: string;
}): Promise<void> => {
    uploadingName.value = trans('socialhq.ai_graphics.label');

    let blob: Blob;

    try {
        const response = await fetch(aiGraphicImage.url(importId), {
            headers: { Accept: 'image/*' },
        });

        if (!response.ok) {
            throw new Error(String(response.status));
        }

        blob = await response.blob();
    } catch {
        uploadingName.value = null;
        toast.error(trans('socialhq_production.creative.ai_upload_failed'));

        return;
    }

    const extension = AI_GRAPHIC_EXTENSIONS[blob.type] ?? 'png';
    const file = new File(
        [blob],
        `ai-graphic-${importId.slice(0, 8)}.${extension}`,
        { type: blob.type || 'image/png' },
    );
    const typedNote = note.value.trim() !== '';
    uploadingName.value = file.name;

    const result = await uploadOne(
        file,
        typedNote ? note.value : aiGraphicNote(prompt),
    );

    uploadingName.value = null;

    if (result === 'uploaded') {
        toastUploaded(1);
    }

    if (result === 'uploaded' && typedNote) {
        note.value = '';
    }
};

const submitting = ref(false);

const sendForReview = (): void => {
    router.post(
        submitCreative.url(props.itemId),
        {},
        {
            preserveScroll: true,
            onStart: () => {
                submitting.value = true;
            },
            onFinish: () => {
                submitting.value = false;
            },
            onError: (errors) => {
                if (errors.creative) {
                    toast.error(errors.creative);
                }
            },
        },
    );
};

const decision = ref<'approve' | 'request_changes'>('approve');
const decisionOpen = ref(false);
const deciding = ref(false);
const decisionError = ref('');

const openApprove = (): void => {
    decision.value = 'approve';
    decisionError.value = '';
    decisionOpen.value = true;
};

const openRequestChanges = (): void => {
    decision.value = 'request_changes';
    decisionError.value = '';
    decisionOpen.value = true;
};

const setDecisionOpen = (open: boolean): void => {
    decisionOpen.value = open;
};

const confirmDecision = (decisionNote: string): void => {
    router.post(
        decision.value === 'approve'
            ? approveCreative.url(props.itemId)
            : requestCreativeChanges.url(props.itemId),
        { note: decisionNote, round: currentRound.value },
        {
            preserveScroll: true,
            onStart: () => {
                deciding.value = true;
            },
            onFinish: () => {
                deciding.value = false;
            },
            onSuccess: () => {
                decisionOpen.value = false;
            },
            onError: (errors) => {
                decisionError.value = errors.note ?? errors.creative ?? '';
            },
        },
    );
};

const downloadUrl = (file: BriefFileRow): string => `${file.url}?download=1`;

// Removing a file of the open round (a wrong or repeated upload).
const fileToRemove = ref<{ file: BriefFileRow; round: number } | null>(null);
const removeOpen = ref(false);
const removing = ref(false);

const askRemoveFile = (file: BriefFileRow, round: number): void => {
    fileToRemove.value = { file, round };
    removeOpen.value = true;
};

const setRemoveOpen = (open: boolean): void => {
    removeOpen.value = open;
};

const confirmRemoveFile = (): void => {
    const target = fileToRemove.value;

    if (target === null) {
        return;
    }

    router.delete(
        destroyFile.url({ item: props.itemId, file: target.file.id }),
        {
            preserveScroll: true,
            onStart: () => {
                removing.value = true;
            },
            onFinish: () => {
                removing.value = false;
                removeOpen.value = false;
            },
            onError: (errors) => {
                if (errors.file) {
                    toast.error(errors.file);
                }
            },
        },
    );
};

// Reopening the approved creative so new files can replace it (approvers).
const reopenOpen = ref(false);
const reopening = ref(false);

const askReopen = (): void => {
    reopenOpen.value = true;
};

const setReopenOpen = (open: boolean): void => {
    reopenOpen.value = open;
};

const confirmReopen = (): void => {
    router.post(
        reopenCreative.url(props.itemId),
        {},
        {
            preserveScroll: true,
            onStart: () => {
                reopening.value = true;
            },
            onFinish: () => {
                reopening.value = false;
                reopenOpen.value = false;
            },
            onError: (errors) => {
                if (errors.creative) {
                    toast.error(errors.creative);
                }
            },
        },
    );
};
</script>

<template>
    <section
        class="rounded-xl border bg-card"
        aria-labelledby="socialhq-creative-title"
        data-testid="item-creative"
    >
        <header
            class="flex flex-wrap items-center justify-between gap-3 px-5 pt-4"
        >
            <h2 id="socialhq-creative-title" class="text-base font-semibold">
                {{ $t('socialhq_production.creative.title') }}
            </h2>
            <div class="flex flex-wrap items-center gap-2">
                <template
                    v-if="brief.stage === 'in_review' && abilities.canApprove"
                >
                    <Button
                        variant="outline"
                        data-testid="item-creative-request-changes"
                        @click="openRequestChanges"
                    >
                        <IconMessageReport />
                        {{ $t('socialhq_production.creative.request_changes') }}
                    </Button>
                    <Button
                        :disabled="abilities.ownCreative"
                        :aria-describedby="
                            abilities.ownCreative
                                ? 'socialhq-creative-own'
                                : undefined
                        "
                        data-testid="item-creative-approve"
                        @click="openApprove"
                    >
                        <IconCheck />
                        {{ $t('socialhq_production.creative.approve') }}
                    </Button>
                    <span
                        v-if="abilities.ownCreative"
                        id="socialhq-creative-own"
                        class="text-xs text-muted-foreground"
                        data-testid="item-creative-approve-own"
                        >{{
                            $t('socialhq_roles.denied.plan.approve_own')
                        }}</span
                    >
                </template>
                <Button
                    v-if="brief.stage === 'approved' && abilities.canApprove"
                    variant="outline"
                    data-testid="item-creative-reopen"
                    @click="askReopen"
                >
                    <IconRefresh />
                    {{ $t('socialhq_production.creative.reopen') }}
                </Button>
                <Button
                    v-if="canSubmit && abilities.canEditCreative"
                    variant="outline"
                    :loading="submitting"
                    data-testid="item-creative-submit"
                    @click="sendForReview"
                >
                    <IconSend />
                    {{ $t('socialhq_production.creative.send_for_review') }}
                </Button>
            </div>
        </header>

        <p
            v-if="brief.stage === 'approved'"
            class="mx-5 mt-3 rounded-lg bg-success-subtle px-3 py-2 text-sm text-success-text"
            data-testid="item-creative-approved"
        >
            {{
                abilities.canApprove
                    ? $t('socialhq_production.creative.approved')
                    : $t('socialhq_production.creative.approved_member')
            }}
        </p>
        <p
            v-else-if="brief.stage === 'in_review'"
            class="mx-5 mt-3 rounded-lg bg-info-subtle px-3 py-2 text-sm text-info-text"
        >
            {{
                abilities.canApprove
                    ? $t('socialhq_production.creative.waiting_review')
                    : $t('socialhq_production.creative.in_review_member')
            }}
        </p>

        <!-- relative: the hidden file input (absolutely positioned) must belong to this panel. Without
             a positioned ancestor it is placed against the layout's <main>, far below its bottom, and
             focusing it scrolls <main> past the page, leaving it blank. -->
        <div
            v-if="acceptsUploads && abilities.canEditCreative"
            class="relative mx-5 mt-4 grid gap-3 rounded-lg border border-dashed p-4"
            data-testid="item-creative-upload"
        >
            <div class="grid gap-2">
                <Label for="socialhq-creative-note">
                    {{ $t('socialhq_production.creative.note_label') }}
                </Label>
                <Textarea
                    id="socialhq-creative-note"
                    v-model="note"
                    class="min-h-12"
                    :placeholder="
                        $t('socialhq_production.creative.note_placeholder')
                    "
                    data-testid="item-creative-note"
                />
            </div>
            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-xs text-muted-foreground">
                    {{ $t('socialhq_production.creative.accepted') }}
                    <template v-if="brief.stage === 'changes_requested'">
                        {{
                            $t('socialhq_production.creative.next_round', {
                                round: String(nextRound),
                            })
                        }}
                    </template>
                </p>
                <input
                    ref="fileInput"
                    type="file"
                    class="sr-only"
                    tabindex="-1"
                    aria-hidden="true"
                    multiple
                    :accept="accept"
                    data-testid="item-creative-file"
                    @change="onFilesChosen"
                />
                <div class="flex flex-wrap items-center gap-2">
                    <AiMissingTooltip
                        v-if="aiGraphicsShown"
                        :message="
                            aiGraphicsMissingKey
                                ? $t(aiGraphicsMissingKey)
                                : null
                        "
                    >
                        <Button
                            variant="outline"
                            class="aria-disabled:cursor-not-allowed aria-disabled:opacity-50"
                            :aria-disabled="
                                aiGraphicsMissingKey ? 'true' : undefined
                            "
                            :disabled="uploadingName !== null"
                            data-testid="item-creative-generate"
                            @click="openAiGraphic"
                        >
                            <IconSparkles />
                            {{ $t('socialhq.ai_graphics.menu_item') }}
                        </Button>
                    </AiMissingTooltip>
                    <Button
                        class="min-w-36"
                        :loading="uploadingName !== null"
                        data-testid="item-creative-pick"
                        @click="pickFiles"
                    >
                        <IconUpload />
                        {{ $t('socialhq_production.creative.upload') }}
                    </Button>
                </div>
            </div>
            <p
                v-if="uploadingName"
                class="text-xs text-muted-foreground"
                role="status"
            >
                {{
                    $t('socialhq_production.creative.uploading', {
                        name: uploadingName,
                    })
                }}
            </p>
        </div>

        <p
            v-if="rounds.length === 0"
            class="px-5 py-4 text-sm text-muted-foreground"
            data-testid="item-creative-empty"
        >
            <!-- Someone who can't upload is told who does (roles audit UX-3). -->
            <template v-if="abilities.canEditCreative">{{
                $t('socialhq_production.creative.empty')
            }}</template>
            <template v-else-if="brief.assignee">{{
                $t('socialhq_production.creative.empty_read', {
                    name: brief.assignee.name,
                })
            }}</template>
            <template v-else>{{
                $t('socialhq_production.creative.empty_read_unassigned')
            }}</template>
        </p>

        <ol v-else class="grid gap-5 px-5 py-4">
            <li
                v-for="round in rounds"
                :key="round.round"
                :data-testid="`item-creative-round-${round.round}`"
            >
                <h3
                    class="mb-2 flex items-center gap-2 text-sm font-medium text-muted-foreground"
                >
                    {{
                        $t('socialhq_production.creative.round', {
                            round: String(round.round),
                        })
                    }}
                    <span
                        v-if="round.round === currentRound"
                        class="text-xs font-normal"
                    >
                        · {{ $t('socialhq_production.creative.round_current') }}
                    </span>
                </h3>
                <ul class="grid gap-3 sm:grid-cols-2">
                    <li
                        v-for="file in round.files"
                        :key="file.id"
                        class="overflow-hidden rounded-lg border bg-background"
                        :data-testid="`item-creative-file-${file.id}`"
                    >
                        <a
                            v-if="file.type === 'image'"
                            :href="file.url"
                            target="_blank"
                            rel="noopener"
                            class="block aspect-[4/3] bg-muted"
                            :aria-label="
                                $t('socialhq_production.creative.open_file', {
                                    name: file.name,
                                })
                            "
                        >
                            <img
                                :src="file.url"
                                :alt="file.name"
                                loading="lazy"
                                class="size-full object-contain"
                            />
                        </a>
                        <video
                            v-else-if="file.type === 'video'"
                            :src="file.url"
                            controls
                            preload="metadata"
                            class="aspect-video w-full bg-black"
                        />
                        <a
                            v-else
                            :href="file.url"
                            target="_blank"
                            rel="noopener"
                            class="flex aspect-[4/3] items-center justify-center bg-muted text-muted-foreground"
                            :aria-label="
                                $t('socialhq_production.creative.open_file', {
                                    name: file.name,
                                })
                            "
                        >
                            <IconFileTypePdf
                                v-if="file.type === 'document'"
                                class="size-10"
                            />
                            <IconPhoto v-else class="size-10" />
                        </a>
                        <div class="grid gap-1 px-3 py-2">
                            <div
                                class="flex items-center justify-between gap-2"
                            >
                                <p class="truncate text-sm font-medium">
                                    {{ file.name }}
                                </p>
                                <div class="flex shrink-0 items-center gap-2">
                                    <a
                                        :href="downloadUrl(file)"
                                        class="text-muted-foreground hover:text-foreground"
                                        :aria-label="
                                            $t(
                                                'socialhq_production.creative.download',
                                            )
                                        "
                                        :title="
                                            $t(
                                                'socialhq_production.creative.download',
                                            )
                                        "
                                    >
                                        <IconDownload class="size-4" />
                                    </a>
                                    <button
                                        v-if="
                                            round.round === openRound &&
                                            abilities.canEditCreative
                                        "
                                        type="button"
                                        class="cursor-pointer text-muted-foreground hover:text-destructive"
                                        :aria-label="
                                            $t(
                                                'socialhq_production.creative.remove_file',
                                                { name: file.name },
                                            )
                                        "
                                        :title="
                                            $t(
                                                'socialhq_production.creative.remove_file',
                                                { name: file.name },
                                            )
                                        "
                                        :data-testid="`item-creative-remove-${file.id}`"
                                        @click="
                                            askRemoveFile(file, round.round)
                                        "
                                    >
                                        <IconTrash class="size-4" />
                                    </button>
                                </div>
                            </div>
                            <p class="text-xs text-muted-foreground">
                                {{ formatSize(file.size) }} ·
                                {{
                                    $t(
                                        'socialhq_production.creative.uploaded_by',
                                        {
                                            name: file.uploader?.name ?? '—',
                                            time: date.formatDateTime(
                                                file.created_at,
                                            ),
                                        },
                                    )
                                }}
                            </p>
                            <p
                                v-if="file.note"
                                class="text-sm whitespace-pre-wrap"
                            >
                                {{ file.note }}
                            </p>
                        </div>
                    </li>
                </ul>
            </li>
        </ol>

        <AiGraphicDialog
            v-if="aiGraphicsShown && !aiGraphicsMissingKey"
            v-model:open="aiGraphicOpen"
            target="file"
            @generated="uploadAiGraphic"
        />

        <CreativeConfirmDialog
            :open="removeOpen"
            :title="
                $t('socialhq_production.creative.remove_title', {
                    name: fileToRemove?.file.name ?? '',
                })
            "
            :description="
                $t('socialhq_production.creative.remove_description', {
                    round: String(fileToRemove?.round ?? ''),
                })
            "
            :confirm-label="$t('socialhq_production.creative.remove_confirm')"
            destructive
            :processing="removing"
            @update:open="setRemoveOpen"
            @confirm="confirmRemoveFile"
        />

        <CreativeConfirmDialog
            :open="reopenOpen"
            :title="$t('socialhq_production.creative.reopen_title')"
            :description="
                $t('socialhq_production.creative.reopen_description', {
                    round: String(currentRound),
                    next: String(currentRound + 1),
                })
            "
            :confirm-label="$t('socialhq_production.creative.reopen')"
            :processing="reopening"
            @update:open="setReopenOpen"
            @confirm="confirmReopen"
        />

        <ReviewDecisionDialog
            :open="decisionOpen"
            :mode="decision"
            :confirm-label="
                decision === 'approve'
                    ? $t('socialhq_production.creative.approve')
                    : $t('socialhq_production.creative.request_changes')
            "
            :processing="deciding"
            :error="decisionError"
            @update:open="setDecisionOpen"
            @confirm="confirmDecision"
        />
    </section>
</template>
