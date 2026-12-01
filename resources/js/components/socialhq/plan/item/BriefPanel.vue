<script setup lang="ts">
import { Link, router, useForm, useHttp } from '@inertiajs/vue3';
import {
    IconAlertTriangle,
    IconCheck,
    IconCopy,
    IconExternalLink,
    IconLayoutKanban,
    IconLoader2,
    IconPalette,
    IconSparkles,
} from '@tabler/icons-vue';
import { trans } from 'laravel-vue-i18n';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

import DatePicker from '@/components/DatePicker.vue';
import { reviewBadgeVariant } from '@/components/socialhq/plan/copyStatus';
import type {
    BriefDetail,
    PlanItemPageAbilities,
    PlanPerson,
} from '@/components/socialhq/plan/item/types';
import {
    toastFirstError,
    toastRequestFailed,
} from '@/components/socialhq/plan/planRequests';
import {
    firstErrorOf,
    serverMessageOf,
} from '@/components/socialhq/requestErrors';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';
import { Textarea } from '@/components/ui/textarea';
import { trackUnsavedWork } from '@/composables/useUnsavedWorkGuard';
import date from '@/date';
import { production } from '@/routes/socialhq/plan';
import {
    ai as draftWithAi,
    store as storeBrief,
    update as updateBrief,
} from '@/routes/socialhq/plan/items/brief';

const props = defineProps<{
    itemId: number;
    brief: BriefDetail | null;
    briefKind: 'graphic' | 'video' | null;
    team: PlanPerson[];
    abilities: PlanItemPageAbilities;
    aiAvailable: boolean;
}>();

type BriefFields = {
    kind: 'graphic' | 'video';
    assignee_id: string;
    due_on: string;
    format_notes: string;
    on_screen_text: string;
    direction: string;
    references: string;
};

type DraftField = 'on_screen_text' | 'direction' | 'references';

const DRAFT_FIELDS: DraftField[] = [
    'on_screen_text',
    'direction',
    'references',
];

const fieldsOf = (brief: BriefDetail | null): BriefFields => ({
    kind: brief?.kind ?? props.briefKind ?? 'graphic',
    assignee_id: brief?.assignee?.id ?? '',
    due_on: brief?.due_on ?? '',
    format_notes: brief?.format_notes ?? '',
    on_screen_text: brief?.on_screen_text ?? '',
    direction: brief?.direction ?? '',
    references: brief?.references ?? '',
});

const form = useForm<BriefFields>(fieldsOf(props.brief));
trackUnsavedWork(() => form.isDirty);

watch(
    () => props.brief,
    (brief) => {
        if (form.isDirty) {
            return;
        }

        form.defaults(fieldsOf(brief));
        form.reset();
    },
);

const linksIn = (text: string): string[] =>
    text
        .split('\n')
        .map((line) => line.trim())
        .filter((line) => /^https?:\/\/\S+$/i.test(line));

const referenceLinks = computed(() => linksIn(form.references));

/**
 * Someone who can't work on this brief reads it as text, empty fields left
 * out (roles audit UX-4); what they typed before a refusal stays readable
 * and copyable (UX-24).
 */
const readOnly = computed(() => !props.abilities.canEditCreative);
const trapped = computed(() => readOnly.value && form.isDirty);
const shown = computed<BriefFields>(() =>
    trapped.value ? form.data() : fieldsOf(props.brief),
);
const shownTexts = computed(() =>
    (
        [
            ['format_notes', 'socialhq_production.brief.format_notes'],
            ['on_screen_text', 'socialhq_production.brief.on_screen_text'],
            ['direction', 'socialhq_production.brief.direction'],
            ['references', 'socialhq_production.brief.references'],
        ] as const
    )
        .map(([field, label]) => ({
            field,
            label,
            text: shown.value[field].trim(),
        }))
        .filter((row) => row.text !== ''),
);
const copied = ref(false);

const copyTypedText = async (): Promise<void> => {
    try {
        await navigator.clipboard.writeText(
            shownTexts.value.map((row) => row.text).join('\n\n'),
        );
        copied.value = true;
    } catch {
        toast.error(trans('socialhq.refusals.request_failed'));
    }
};

const creating = ref(false);

const createBrief = (): void => {
    router.post(
        storeBrief.url(props.itemId),
        {},
        {
            preserveScroll: true,
            onStart: () => {
                creating.value = true;
            },
            onFinish: () => {
                creating.value = false;
            },
            onError: toastFirstError,
            onHttpException: toastRequestFailed,
        },
    );
};

const setDueOn = (value: string | null): void => {
    form.due_on = value ?? '';
};

const save = (): void => {
    form.transform((data) => ({
        ...data,
        assignee_id: data.assignee_id === '' ? null : data.assignee_id,
        due_on: data.due_on === '' ? null : data.due_on,
    })).put(updateBrief.url(props.itemId), {
        preserveScroll: true,
        onSuccess: () => {
            form.defaults();
            toast.success(trans('socialhq_production.brief.saved'));
        },
    });
};

const aiHttp = useHttp<Record<string, never>, Record<DraftField, string>>({});
const aiError = ref('');
const pending = ref<Partial<Record<DraftField, string>>>({});
const hasPending = computed(() => Object.keys(pending.value).length > 0);

onBeforeUnmount(() => {
    aiHttp.cancel();
});

const draftBrief = async (): Promise<void> => {
    if (aiHttp.processing) {
        return;
    }

    aiError.value = '';
    pending.value = {};

    try {
        const draft = await aiHttp.post(draftWithAi.url(props.itemId));

        // A 422 resolves with nothing and fills aiHttp.errors.
        if (!draft) {
            aiError.value =
                firstErrorOf(
                    aiHttp.errors as Record<string, string | undefined>,
                ) ?? trans('socialhq_production.brief.ai_failed');

            return;
        }

        const conflicts: Partial<Record<DraftField, string>> = {};

        DRAFT_FIELDS.forEach((field) => {
            const suggestion = (draft[field] ?? '').trim();

            if (suggestion === '') {
                return;
            }

            if (form[field].trim() === '') {
                form[field] = suggestion;
            } else if (form[field].trim() !== suggestion) {
                conflicts[field] = suggestion;
            }
        });

        pending.value = conflicts;

        if (!hasPending.value) {
            toast.success(trans('socialhq_production.brief.ai_filled'));
        }
    } catch (exception) {
        aiError.value =
            serverMessageOf(exception) ??
            trans('socialhq_production.brief.ai_failed');
    }
};

const keepMine = (): void => {
    pending.value = {};
};

const replaceWithDraft = (): void => {
    (Object.keys(pending.value) as DraftField[]).forEach((field) => {
        form[field] = pending.value[field] ?? form[field];
    });
    pending.value = {};
};
</script>

<template>
    <section
        class="rounded-xl border bg-card"
        aria-labelledby="socialhq-brief-title"
        data-testid="item-brief"
    >
        <header
            class="flex flex-wrap items-center justify-between gap-3 px-5 pt-4"
        >
            <h2
                id="socialhq-brief-title"
                class="flex items-center gap-2 text-base font-semibold"
            >
                <IconPalette class="size-4 text-muted-foreground" />
                {{ $t('socialhq_production.brief.title') }}
                <Badge
                    v-if="brief"
                    :variant="reviewBadgeVariant(brief.stage)"
                    data-testid="item-brief-stage"
                >
                    {{ $t(`socialhq_production.brief.stages.${brief.stage}`) }}
                </Badge>
            </h2>
            <div v-if="brief" class="flex flex-wrap items-center gap-2">
                <Button
                    v-if="aiAvailable && abilities.canEditCreative"
                    variant="ghost"
                    class="min-w-44 bg-primary-subtle text-primary-text hover:bg-primary-subtle/80"
                    :disabled="aiHttp.processing"
                    :aria-busy="aiHttp.processing || undefined"
                    data-testid="item-brief-ai"
                    @click="draftBrief"
                >
                    <!-- The label stays next to the spinner: a draft takes several seconds. -->
                    <IconLoader2
                        v-if="aiHttp.processing"
                        class="animate-spin"
                        aria-hidden="true"
                    />
                    <IconSparkles v-else />
                    {{
                        aiHttp.processing
                            ? $t('socialhq_production.brief.drafting_ai')
                            : $t('socialhq_production.brief.draft_ai')
                    }}
                </Button>
                <Button variant="outline" as-child>
                    <Link
                        :href="production.url({ query: { brief: brief.id } })"
                        data-testid="item-brief-board"
                    >
                        <IconLayoutKanban />
                        {{ $t('socialhq_production.brief.open_board') }}
                    </Link>
                </Button>
            </div>
        </header>

        <div
            v-if="!brief"
            class="flex flex-wrap items-center justify-between gap-3 px-5 py-4"
            data-testid="item-brief-needed"
        >
            <!-- Someone who can't start it is told who does (roles audit UX-3). -->
            <p class="text-sm text-muted-foreground">
                {{
                    abilities.canManage
                        ? $t(`socialhq_production.brief.needed.${briefKind}`)
                        : $t(
                              `socialhq_production.brief.needed_member.${briefKind}`,
                          )
                }}
            </p>
            <Button
                v-if="abilities.canManage"
                :loading="creating"
                data-testid="item-brief-create"
                @click="createBrief"
            >
                {{ $t('socialhq_production.brief.create') }}
            </Button>
        </div>

        <div
            v-else-if="readOnly"
            class="grid gap-5 px-5 pt-4 pb-5"
            data-testid="item-brief-read"
        >
            <div
                v-if="trapped"
                class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-warning/30 bg-warning/10 px-3 py-2 text-sm text-foreground"
                role="status"
                data-testid="item-brief-trapped"
            >
                <span class="flex min-w-0 items-start gap-2">
                    <IconAlertTriangle
                        class="mt-0.5 size-4 shrink-0 text-warning"
                        aria-hidden="true"
                    />
                    {{ $t('socialhq_production.item.copy.unsaved_refused') }}
                </span>
                <Button
                    size="sm"
                    variant="outline"
                    data-testid="item-brief-copy-text"
                    @click="copyTypedText"
                >
                    <IconCheck v-if="copied" />
                    <IconCopy v-else />
                    {{
                        copied
                            ? $t('socialhq_production.item.copy.copied')
                            : $t('socialhq_production.item.copy.copy_text')
                    }}
                </Button>
            </div>
            <dl class="grid gap-4 sm:grid-cols-3">
                <div class="grid gap-1">
                    <dt class="text-xs text-muted-foreground">
                        {{ $t('socialhq_production.brief.kind') }}
                    </dt>
                    <dd class="text-sm font-medium">
                        {{
                            $t(`socialhq_production.brief.kinds.${shown.kind}`)
                        }}
                    </dd>
                </div>
                <div class="grid gap-1">
                    <dt class="text-xs text-muted-foreground">
                        {{ $t('socialhq_production.brief.assignee') }}
                    </dt>
                    <dd
                        class="text-sm font-medium"
                        data-testid="item-brief-read-assignee"
                    >
                        {{
                            brief.assignee?.name ??
                            $t('socialhq_production.brief.unassigned')
                        }}
                    </dd>
                </div>
                <div class="grid gap-1">
                    <dt class="text-xs text-muted-foreground">
                        {{ $t('socialhq_production.brief.due_on') }}
                    </dt>
                    <dd class="text-sm font-medium">
                        {{
                            brief.due_on
                                ? date.formatDateOnly(brief.due_on)
                                : $t('socialhq_production.brief.no_due')
                        }}
                    </dd>
                </div>
            </dl>
            <dl v-if="shownTexts.length" class="grid gap-4">
                <div
                    v-for="row in shownTexts"
                    :key="row.field"
                    class="grid gap-1.5"
                >
                    <dt class="text-sm font-medium">{{ $t(row.label) }}</dt>
                    <dd
                        v-if="row.field === 'references'"
                        class="grid gap-1 text-sm"
                        data-testid="item-brief-read-references"
                    >
                        <template
                            v-for="(line, index) in row.text.split('\n')"
                            :key="index"
                        >
                            <a
                                v-if="linksIn(line).length"
                                :href="line.trim()"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex max-w-full items-center gap-1 text-primary-text hover:underline"
                            >
                                <IconExternalLink
                                    class="size-3.5 shrink-0"
                                    aria-hidden="true"
                                />
                                <span class="truncate">{{ line.trim() }}</span>
                            </a>
                            <span v-else-if="line.trim() !== ''">{{
                                line
                            }}</span>
                        </template>
                    </dd>
                    <dd
                        v-else
                        class="text-sm leading-relaxed break-words whitespace-pre-line text-foreground"
                        :data-testid="`item-brief-read-${row.field}`"
                    >
                        {{ row.text }}
                    </dd>
                </div>
            </dl>
            <!-- An empty brief names who fills it in, never asks the reader to (roles audit UX-3). -->
            <p
                v-else
                class="text-sm text-muted-foreground"
                data-testid="item-brief-read-empty"
            >
                {{
                    brief.assignee
                        ? $t('socialhq_production.brief.empty_read', {
                              name: brief.assignee.name,
                          })
                        : $t('socialhq_production.brief.empty_read_unassigned')
                }}
            </p>
        </div>

        <form
            v-else
            class="grid gap-5 px-5 pt-4 pb-5"
            data-testid="item-brief-form"
            @submit.prevent="save"
        >
            <fieldset class="contents" data-testid="item-brief-fields">
                <p
                    v-if="aiError"
                    class="text-sm text-destructive-text"
                    role="alert"
                    data-testid="item-brief-ai-error"
                >
                    {{ aiError }}
                </p>
                <div
                    v-if="hasPending"
                    class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-info-subtle px-3 py-2 text-sm text-info-text"
                    role="status"
                    data-testid="item-brief-ai-conflict"
                >
                    <span>{{
                        $t('socialhq_production.brief.ai_conflict')
                    }}</span>
                    <span class="flex gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            data-testid="item-brief-ai-keep"
                            @click="keepMine"
                        >
                            {{ $t('socialhq_production.brief.ai_keep') }}
                        </Button>
                        <Button
                            type="button"
                            size="sm"
                            data-testid="item-brief-ai-replace"
                            @click="replaceWithDraft"
                        >
                            {{ $t('socialhq_production.brief.ai_replace') }}
                        </Button>
                    </span>
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="grid gap-2">
                        <Label for="socialhq-brief-kind">
                            {{ $t('socialhq_production.brief.kind') }}
                        </Label>
                        <NativeSelect
                            id="socialhq-brief-kind"
                            v-model="form.kind"
                            class="w-full"
                            disabled
                            data-testid="item-brief-kind"
                        >
                            <NativeSelectOption value="graphic">
                                {{
                                    $t(
                                        'socialhq_production.brief.kinds.graphic',
                                    )
                                }}
                            </NativeSelectOption>
                            <NativeSelectOption value="video">
                                {{
                                    $t('socialhq_production.brief.kinds.video')
                                }}
                            </NativeSelectOption>
                        </NativeSelect>
                    </div>
                    <div class="grid gap-2">
                        <Label for="socialhq-brief-assignee">
                            {{ $t('socialhq_production.brief.assignee') }}
                        </Label>
                        <NativeSelect
                            id="socialhq-brief-assignee"
                            v-model="form.assignee_id"
                            class="w-full"
                            :disabled="!abilities.canManage"
                            :aria-invalid="
                                form.errors.assignee_id ? true : undefined
                            "
                            data-testid="item-brief-assignee"
                        >
                            <NativeSelectOption value="">
                                {{ $t('socialhq_production.brief.unassigned') }}
                            </NativeSelectOption>
                            <NativeSelectOption
                                v-for="person in team"
                                :key="person.id"
                                :value="person.id"
                            >
                                {{ person.name }}
                            </NativeSelectOption>
                        </NativeSelect>
                        <p
                            v-if="form.errors.assignee_id"
                            class="text-sm text-destructive-text"
                        >
                            {{ form.errors.assignee_id }}
                        </p>
                        <p
                            v-else-if="
                                abilities.canManage &&
                                brief?.assignee_stranded &&
                                form.assignee_id === brief.assignee?.id
                            "
                            class="flex items-start gap-1.5 text-sm text-foreground"
                            data-testid="item-brief-assignee-stranded"
                        >
                            <IconAlertTriangle
                                class="mt-0.5 size-4 shrink-0 text-warning"
                                aria-hidden="true"
                            />
                            <span>
                                {{
                                    $t(
                                        'socialhq_production.brief.assignee_stranded',
                                        { name: brief.assignee?.name ?? '' },
                                    )
                                }}
                            </span>
                        </p>
                    </div>
                    <div class="grid gap-2">
                        <Label for="socialhq-brief-due">
                            {{ $t('socialhq_production.brief.due_on') }}
                        </Label>
                        <DatePicker
                            name="socialhq-brief-due"
                            :model-value="form.due_on"
                            :show-time="false"
                            align="start"
                            data-testid="item-brief-due"
                            @update:model-value="setDueOn"
                        />
                        <p
                            v-if="form.errors.due_on"
                            class="text-sm text-destructive-text"
                        >
                            {{ form.errors.due_on }}
                        </p>
                    </div>
                </div>

                <div class="grid gap-2">
                    <Label for="socialhq-brief-format">
                        {{ $t('socialhq_production.brief.format_notes') }}
                    </Label>
                    <Textarea
                        id="socialhq-brief-format"
                        v-model="form.format_notes"
                        class="min-h-16"
                        data-testid="item-brief-format"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="socialhq-brief-text">
                        {{ $t('socialhq_production.brief.on_screen_text') }}
                    </Label>
                    <Textarea
                        id="socialhq-brief-text"
                        v-model="form.on_screen_text"
                        class="min-h-24"
                        :placeholder="
                            $t(
                                'socialhq_production.brief.on_screen_text_placeholder',
                            )
                        "
                        data-testid="item-brief-text"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="socialhq-brief-direction">
                        {{ $t('socialhq_production.brief.direction') }}
                    </Label>
                    <Textarea
                        id="socialhq-brief-direction"
                        v-model="form.direction"
                        class="min-h-32"
                        :placeholder="
                            $t(
                                'socialhq_production.brief.direction_placeholder',
                            )
                        "
                        data-testid="item-brief-direction"
                    />
                </div>
                <div class="grid gap-2">
                    <Label for="socialhq-brief-references">
                        {{ $t('socialhq_production.brief.references') }}
                    </Label>
                    <Textarea
                        id="socialhq-brief-references"
                        v-model="form.references"
                        class="min-h-20"
                        :placeholder="
                            $t(
                                'socialhq_production.brief.references_placeholder',
                            )
                        "
                        data-testid="item-brief-references"
                    />
                    <ul
                        v-if="referenceLinks.length"
                        class="grid gap-1 text-sm"
                        data-testid="item-brief-reference-links"
                    >
                        <li v-for="link in referenceLinks" :key="link">
                            <a
                                :href="link"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex max-w-full items-center gap-1 text-primary-text hover:underline"
                            >
                                <IconExternalLink class="size-3.5 shrink-0" />
                                <span class="truncate">{{ link }}</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </fieldset>

            <div class="flex justify-end">
                <Button
                    type="submit"
                    :disabled="!form.isDirty"
                    :loading="form.processing"
                    data-testid="item-brief-save"
                >
                    {{ $t('socialhq_production.brief.save') }}
                </Button>
            </div>
        </form>
    </section>
</template>
