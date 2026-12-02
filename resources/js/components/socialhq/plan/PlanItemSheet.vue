<script setup lang="ts">
import type { Page } from '@inertiajs/core';
import { Link, router, useForm } from '@inertiajs/vue3';
import { IconArrowBackUp, IconExternalLink, IconX } from '@tabler/icons-vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

import ConfirmDeleteModal from '@/components/ConfirmDeleteModal.vue';
import { channelLabel } from '@/components/socialhq/channelLabel';
import { localizedDay } from '@/components/socialhq/localizedDay';
import MustHaveBadge from '@/components/socialhq/plan/MustHaveBadge.vue';
import {
    offerToMovePosts,
    toastFirstError,
    toastRequestFailed,
} from '@/components/socialhq/plan/planRequests';
import { placeOfZone } from '@/components/socialhq/plan/postingTime';
import {
    askPostsChoice,
    type PostsChoice,
} from '@/components/socialhq/plan/postsChoice';
import type {
    PlanChannel,
    PlanEvent,
    PlanItem,
    PlanOwner,
} from '@/components/socialhq/plan/types';
import UnsupportedDetailsNote from '@/components/socialhq/plan/UnsupportedDetailsNote.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    NativeSelect,
    NativeSelectOption,
} from '@/components/ui/native-select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Textarea } from '@/components/ui/textarea';
import date from '@/date';
import dayjs from '@/dayjs';
import { userTimezone } from '@/preferences';
import {
    destroy as destroyItem,
    drop as dropItem,
    restore as restoreItem,
    show as showItem,
    store as storeItem,
    update as updateItem,
} from '@/routes/socialhq/plan/items';

const props = defineProps<{
    item: PlanItem | null;
    /** The item picked on the board (null for a new one), even while it is gone from `item`. */
    itemId: number | null;
    defaultDay: string | null;
    month: string;
    channels: PlanChannel[];
    events: PlanEvent[];
    owners: PlanOwner[];
    pillars: string[];
    creatives: string[];
    canWork: boolean;
    /** The zone a new posting time is written in (the main audience zone). */
    mainTimezone: string;
}>();

const open = defineModel<boolean>('open', { default: false });

const confirmDelete = ref<InstanceType<typeof ConfirmDeleteModal> | null>(null);
const statusProcessing = ref(false);

/**
 * The item the sheet was opened on (null for a new one). It stays fixed while the
 * sheet is open, so an item that disappears (new AI suggestions replace it while
 * generation runs, or someone deletes it) never turns the edit into an "Add".
 */
const editingId = ref<number | null>(null);
const deleting = ref(false);

const form = useForm({
    scheduled_on: '',
    social_account_id: '',
    content_type: '',
    creative: 'image',
    pillar: '',
    title: '',
    objective: '',
    angle: '',
    event_id: '',
    owner_id: '',
    time_hour: '',
    time_minute: '00',
});

const HOURS = Array.from({ length: 24 }, (_, hour) =>
    String(hour).padStart(2, '0'),
);
const STEP_MINUTES = Array.from({ length: 12 }, (_, step) =>
    String(step * 5).padStart(2, '0'),
);

/** Every 5 minutes, plus the item's own minute when it is not on that step. */
const minuteOptions = computed(() =>
    STEP_MINUTES.includes(form.time_minute)
        ? STEP_MINUTES
        : [...STEP_MINUTES, form.time_minute].sort(),
);

/** The item's own zone for a time it already has, else the main audience zone. */
const timeZone = computed(
    () => props.item?.suggested_timezone ?? props.mainTimezone,
);

/** The picked time in the viewer's zone, when that zone is another one. */
const viewerTime = computed(() => {
    if (
        !form.time_hour ||
        !form.scheduled_on ||
        timeZone.value === userTimezone.value
    ) {
        return null;
    }

    const instant = dayjs
        .tz(
            `${form.scheduled_on} ${form.time_hour}:${form.time_minute}`,
            timeZone.value,
        )
        .toISOString();

    return date.formatTimeInTimezone(instant, userTimezone.value);
});

/** The time is sent as suggested_time and suggested_timezone, which are not form fields. */
const timeError = computed(() => {
    const errors = form.errors as Record<string, string | undefined>;

    return errors.suggested_time ?? errors.suggested_timezone ?? null;
});

const clearTime = (): void => {
    form.time_hour = '';
    form.time_minute = '00';
};

const days = computed(() => {
    const start = localizedDay(`${props.month}-01`);

    return Array.from({ length: start.daysInMonth() }, (_, index) => {
        const day = start.add(index, 'day');

        return {
            value: day.format('YYYY-MM-DD'),
            label: day.format('ddd D MMMM'),
        };
    });
});

/**
 * The item's channel stays pickable even when it is no longer connected.
 * Each says its network: a brand's channels usually share its name.
 */
const channelOptions = computed(() => {
    const options = props.channels.map((channel) => ({
        value: channel.id,
        label: channelLabel(channel.name, channel.platform),
    }));

    if (
        props.item?.social_account_id &&
        !options.some(
            (option) => option.value === props.item?.social_account_id,
        )
    ) {
        options.push({
            value: props.item.social_account_id,
            label:
                channelLabel(null, props.item.platform) ||
                props.item.social_account_id,
        });
    }

    return options;
});

const contentTypes = computed(
    () =>
        props.channels.find((channel) => channel.id === form.social_account_id)
            ?.content_types ?? [],
);

const pillarOptions = computed(() =>
    props.item?.pillar && !props.pillars.includes(props.item.pillar)
        ? [...props.pillars, props.item.pillar]
        : props.pillars,
);

const isNew = computed(() => editingId.value === null);

/**
 * An event's option: the item's own row when it already links to one of the
 * event's countries, so saving keeps the link it has.
 */
const eventOptionValue = (event: PlanEvent): string =>
    props.item?.event_id && event.ids.includes(props.item.event_id)
        ? String(props.item.event_id)
        : String(event.id);

const fill = (): void => {
    form.clearErrors();

    const item = props.item;
    editingId.value = item?.id ?? null;
    deleting.value = false;
    const channelId = item?.social_account_id ?? props.channels[0]?.id ?? '';

    form.scheduled_on =
        item?.scheduled_on ?? props.defaultDay ?? days.value[0]?.value ?? '';
    form.social_account_id = channelId;
    form.content_type =
        item?.content_type ??
        props.channels.find((channel) => channel.id === channelId)
            ?.content_types[0]?.value ??
        '';
    form.creative = item?.creative ?? 'image';
    form.pillar = item?.pillar ?? '';
    form.title = item?.title ?? '';
    form.objective = item?.objective ?? '';
    form.angle = item?.angle ?? '';
    form.event_id = item?.event_id ? String(item.event_id) : '';
    form.owner_id = item?.owner_id ?? '';
    form.time_hour = item?.suggested_time?.slice(0, 2) ?? '';
    form.time_minute = item?.suggested_time?.slice(3, 5) ?? '00';
    form.defaults();
};

watch(open, (isOpen) => {
    if (isOpen) {
        fill();
    }
});

// The sheet stays open while another card or day is picked (QA 2026-11-18,
// item 8): it shows that one instead.
watch(
    () => [props.itemId, props.defaultDay] as const,
    () => {
        if (open.value) {
            fill();
        }
    },
);

/**
 * Runs a switch to another item or day, unless this one has unsaved changes:
 * then a toast says so and offers to discard them and switch.
 */
const switchTo = (apply: () => void): void => {
    if (!open.value || !form.isDirty) {
        apply();

        return;
    }

    toast(trans('socialhq_plan.sheet.unsaved_switch'), {
        id: 'plan-sheet-unsaved',
        testId: 'plan-sheet-unsaved-toast',
        duration: 10000,
        action: {
            label: trans('socialhq_plan.sheet.discard_switch'),
            onClick: apply,
        },
    });
};

defineExpose({ switchTo });

/**
 * Clicks on the plan's cards, days and "Add item" keep the sheet open, so the
 * click opens what it was on instead of only closing the sheet.
 */
const keepOpenForPlanClicks = (event: Event): void => {
    const original = (event as CustomEvent<{ originalEvent?: Event }>).detail
        ?.originalEvent;
    const target = (original?.target ?? event.target) as Element | null;

    if (target?.closest?.('[data-plan-board]')) {
        event.preventDefault();
    }
};

watch(
    () => props.item,
    (item) => {
        if (!open.value || props.itemId === null || item !== null) {
            return;
        }

        open.value = false;

        if (!deleting.value) {
            toast.info(trans('socialhq_plan.sheet.item_gone'));
        }
    },
);

/**
 * Another channel keeps the format when it offers it, else takes its first.
 * A watcher, not the select's change event, which fires before the select's
 * v-model has updated the form (the format went blank). A channel no longer
 * connected offers none, and its item keeps the format it has.
 */
watch(
    () => form.social_account_id,
    () => {
        if (
            contentTypes.value.length > 0 &&
            !contentTypes.value.some((type) => type.value === form.content_type)
        ) {
            form.content_type = contentTypes.value[0]?.value ?? '';
        }
    },
);

const close = (): void => {
    open.value = false;
};

/**
 * What a save changes for the item's posts that will still go out: a new
 * channel or format leaves them made for the old one, so it asks first.
 */
const postsChange = (): 'channel' | 'format' | null => {
    const item = props.item;

    if (editingId.value === null || !item || item.upcoming_posts.length === 0) {
        return null;
    }

    if (form.social_account_id !== item.social_account_id) {
        return 'channel';
    }

    return form.content_type !== item.content_type ? 'format' : null;
};

/** Refusals no field shows (the post still set to go out) come back as a toast. */
const toastFormError = (errors: Record<string, string>): void => {
    if (errors.posts) {
        toast.error(errors.posts);
    }
};

const save = async (): Promise<void> => {
    const change = postsChange();
    let posts: PostsChoice | null = null;

    if (change && props.item) {
        posts = await askPostsChoice(change, props.item.upcoming_posts);

        if (!posts) {
            return;
        }
    }

    const editedId = editingId.value;
    const movedDay =
        editedId !== null &&
        props.item !== null &&
        form.scheduled_on !== props.item.scheduled_on;
    const options = {
        preserveScroll: true,
        onSuccess: (page: Page) => {
            close();

            if (movedDay) {
                offerToMovePosts(
                    (page.props.items as PlanItem[] | undefined)?.find(
                        (item) => item.id === editedId,
                    ),
                );
            }
        },
        onError: toastFormError,
    };

    form.transform(({ time_hour, time_minute, ...data }) => ({
        ...data,
        suggested_time: time_hour ? `${time_hour}:${time_minute}` : null,
        suggested_timezone: time_hour ? timeZone.value : null,
        pillar: data.pillar || null,
        objective: data.objective || null,
        angle: data.angle || null,
        event_id: data.event_id ? Number(data.event_id) : null,
        owner_id: data.owner_id || null,
        ...(posts ? { posts } : {}),
    }));

    if (editingId.value === null) {
        form.post(storeItem.url(props.month), options);
    } else if (props.item) {
        form.put(updateItem.url(props.item.id), options);
    }
};

/** Dropping an item whose post will still go out asks first what happens to that post. */
const toggleDropped = async (): Promise<void> => {
    if (!props.item) {
        return;
    }

    const restoring = props.item.status === 'dropped';
    const route = restoring
        ? restoreItem.url(props.item.id)
        : dropItem.url(props.item.id);
    let data: Record<string, string> = {};

    if (!restoring && props.item.upcoming_posts.length > 0) {
        const choice = await askPostsChoice('drop', props.item.upcoming_posts);

        if (!choice) {
            return;
        }

        data = { posts: choice };
    }

    router.post(route, data, {
        preserveScroll: true,
        onStart: () => {
            statusProcessing.value = true;
        },
        onFinish: () => {
            statusProcessing.value = false;
        },
        onSuccess: close,
        onError: toastFirstError,
        onHttpException: toastRequestFailed,
    });
};

/**
 * Marks the delete so the sheet closes quietly when the item leaves the list.
 * Settles in onFinish, after any outcome.
 */
const deleteItem =
    (url: string, data: Record<string, string> = {}) =>
    (): Promise<void> =>
        new Promise((resolve, reject) => {
            let deleted = false;
            deleting.value = true;

            router.delete(url, {
                data,
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    deleted = true;
                },
                onError: toastFirstError,
                onHttpException: toastRequestFailed,
                onNetworkError: toastRequestFailed,
                onFinish: () => {
                    if (deleted) {
                        resolve();
                    } else {
                        deleting.value = false;
                        reject();
                    }
                },
            });
        });

/**
 * Deleting an item with approved work is for approvers: the server refuses with a message saying to drop it instead.
 * An item whose post will still go out asks what happens to that post, in place of the plain confirmation.
 */
const askDelete = async (): Promise<void> => {
    if (!props.item) {
        return;
    }

    const url = destroyItem.url(props.item.id);

    if (props.item.upcoming_posts.length === 0) {
        confirmDelete.value?.open({ url, request: deleteItem(url) });

        return;
    }

    const choice = await askPostsChoice('delete', props.item.upcoming_posts);

    if (choice) {
        await deleteItem(url, { posts: choice })().catch(() => undefined);
    }
};
/**
 * Someone who can't change the item reads it as label and value rows, empty
 * ones left out, nothing that looks editable (roles audit UX-4).
 */
const readRows = computed(() => {
    const item = props.item;

    if (!item) {
        return [];
    }

    const day = days.value.find((option) => option.value === item.scheduled_on);
    const channel = channelOptions.value.find(
        (option) => option.value === item.social_account_id,
    );
    const event = props.events.find(
        (option) =>
            item.event_id !== null && option.ids.includes(item.event_id),
    );
    const owner = props.owners.find((person) => person.id === item.owner_id);
    const time = item.suggested_at
        ? `${date.formatTimeInTimezone(item.suggested_at, timeZone.value)} · ${placeOfZone(timeZone.value)}`
        : null;

    // Values are text, or a lang key (`valueKey`) the template translates.
    const rows: {
        key: string;
        label: string;
        value?: string | null;
        valueKey?: string;
    }[] = [
        {
            key: 'day',
            label: 'socialhq_plan.sheet.day',
            value: day?.label ?? item.scheduled_on,
        },
        { key: 'time', label: 'socialhq_plan.sheet.time', value: time },
        {
            key: 'channel',
            label: 'socialhq_plan.sheet.channel',
            value: channel?.label ?? null,
        },
        {
            key: 'format',
            label: 'socialhq_plan.sheet.format',
            value: item.content_type_label,
        },
        {
            key: 'creative',
            label: 'socialhq_plan.sheet.creative',
            valueKey: `socialhq_plan.creative.${item.creative}`,
        },
        {
            key: 'pillar',
            label: 'socialhq_plan.sheet.pillar',
            value: item.pillar,
        },
        {
            key: 'owner',
            label: 'socialhq_plan.sheet.owner',
            value: owner?.name ?? null,
        },
        {
            key: 'event',
            label: 'socialhq_plan.sheet.event',
            value: event?.name ?? null,
        },
        {
            key: 'objective',
            label: 'socialhq_plan.sheet.objective',
            value: item.objective,
        },
        {
            key: 'angle',
            label: 'socialhq_plan.sheet.angle',
            value: item.angle,
        },
    ];

    return rows.filter(
        (row) => row.valueKey !== undefined || (row.value ?? '').trim() !== '',
    );
});

// Roles review L9: an item's owner writes its copy, so only people whose role
// writes copy are offered, plus whoever owns it now.
const ownerChoices = computed(() =>
    props.owners.filter(
        (owner) => owner.can_own !== false || owner.id === form.owner_id,
    ),
);
</script>

<template>
    <div class="contents">
        <Sheet v-model:open="open" :modal="false">
            <SheetContent
                class="w-full gap-0 sm:max-w-md"
                data-testid="plan-item-sheet"
                @interact-outside="keepOpenForPlanClicks"
            >
                <SheetHeader class="border-b border-border px-5 py-4 pe-14">
                    <div class="flex items-center gap-2">
                        <SheetTitle data-testid="plan-item-sheet-title">
                            {{
                                isNew
                                    ? $t('socialhq_plan.sheet.add_title')
                                    : canWork
                                      ? $t('socialhq_plan.sheet.edit_title')
                                      : $t('socialhq_plan.sheet.details_title')
                            }}
                        </SheetTitle>
                        <Badge
                            v-if="item && item.status !== 'planned'"
                            :variant="
                                item.status === 'suggested' ? 'info' : 'outline'
                            "
                            class="px-1.5"
                        >
                            {{ $t(`socialhq_plan.item_status.${item.status}`) }}
                        </Badge>
                        <MustHaveBadge
                            v-if="item?.must_have"
                            data-testid="plan-item-sheet-must-have"
                        />
                    </div>
                    <SheetDescription>
                        {{
                            canWork
                                ? $t('socialhq_plan.sheet.description')
                                : $t('socialhq_plan.sheet.read_only')
                        }}
                    </SheetDescription>
                    <Link
                        v-if="item"
                        :href="showItem.url(item.id)"
                        class="mt-1 inline-flex w-fit items-center gap-1 text-sm font-medium text-primary-text hover:text-primary-text-hover"
                        data-testid="plan-item-open-page"
                    >
                        {{ $t('socialhq_plan.sheet.open_item') }}
                        <IconExternalLink class="size-3.5" aria-hidden="true" />
                    </Link>
                </SheetHeader>

                <!-- Someone who can't change the item reads it (roles audit UX-4). -->
                <div
                    v-if="!canWork && item"
                    class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-5 py-4"
                    data-testid="plan-item-read"
                >
                    <h3
                        class="text-base leading-snug font-medium text-foreground"
                        data-testid="plan-item-read-title"
                    >
                        {{ item.title }}
                    </h3>
                    <dl class="grid gap-3">
                        <div
                            v-for="row in readRows"
                            :key="row.key"
                            class="grid gap-0.5"
                            :data-testid="`plan-item-read-${row.key}`"
                        >
                            <dt class="text-xs text-muted-foreground">
                                {{ $t(row.label) }}
                            </dt>
                            <dd
                                class="text-sm break-words whitespace-pre-line text-foreground"
                            >
                                {{
                                    row.valueKey ? $t(row.valueKey) : row.value
                                }}
                            </dd>
                        </div>
                    </dl>
                    <UnsupportedDetailsNote
                        v-if="item.unsupported_details.length > 0"
                        :details="item.unsupported_details"
                        :title="$t('socialhq_plan.unsupported.title')"
                        :body="$t('socialhq_plan.unsupported.body')"
                        data-testid="plan-item-unsupported"
                    />
                </div>

                <form
                    v-else
                    id="plan-item-form"
                    class="flex min-h-0 flex-1 flex-col gap-4 overflow-y-auto px-5 py-4 [&_[data-slot=native-select-wrapper]]:w-full"
                    @submit.prevent="save"
                >
                    <fieldset :disabled="!canWork" class="contents">
                        <div class="flex flex-col gap-2">
                            <Label for="plan-item-title">{{
                                $t('socialhq_plan.sheet.title')
                            }}</Label>
                            <Input
                                id="plan-item-title"
                                v-model="form.title"
                                :placeholder="
                                    $t('socialhq_plan.sheet.title_placeholder')
                                "
                                :aria-invalid="!!form.errors.title || undefined"
                                data-testid="plan-item-title"
                            />
                            <p
                                v-if="form.errors.title"
                                class="text-sm text-destructive"
                            >
                                {{ form.errors.title }}
                            </p>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="col-span-2 flex flex-col gap-2">
                                <Label for="plan-item-day">{{
                                    $t('socialhq_plan.sheet.day')
                                }}</Label>
                                <NativeSelect
                                    id="plan-item-day"
                                    v-model="form.scheduled_on"
                                    class="capitalize"
                                    data-testid="plan-item-day"
                                >
                                    <NativeSelectOption
                                        v-for="day in days"
                                        :key="day.value"
                                        :value="day.value"
                                    >
                                        {{ day.label }}
                                    </NativeSelectOption>
                                </NativeSelect>
                                <p
                                    v-if="form.errors.scheduled_on"
                                    class="text-sm text-destructive"
                                >
                                    {{ form.errors.scheduled_on }}
                                </p>
                            </div>

                            <fieldset
                                class="col-span-2 flex flex-col gap-2"
                                aria-describedby="plan-item-time-help"
                            >
                                <legend class="mb-2 text-sm font-medium">
                                    {{ $t('socialhq_plan.sheet.time') }}
                                </legend>
                                <div class="flex items-center gap-2">
                                    <NativeSelect
                                        v-model="form.time_hour"
                                        class="w-28"
                                        :aria-label="
                                            $t('socialhq_plan.sheet.time')
                                        "
                                        data-testid="plan-item-time-hour"
                                    >
                                        <NativeSelectOption value="">{{
                                            $t('socialhq_plan.list.no_time')
                                        }}</NativeSelectOption>
                                        <NativeSelectOption
                                            v-for="hour in HOURS"
                                            :key="hour"
                                            :value="hour"
                                        >
                                            {{ date.formatHourOption(hour) }}
                                        </NativeSelectOption>
                                    </NativeSelect>
                                    <span aria-hidden="true">:</span>
                                    <NativeSelect
                                        v-model="form.time_minute"
                                        class="w-20"
                                        :disabled="!form.time_hour"
                                        :aria-label="
                                            $t('socialhq_plan.sheet.time')
                                        "
                                        data-testid="plan-item-time-minute"
                                    >
                                        <NativeSelectOption
                                            v-for="minute in minuteOptions"
                                            :key="minute"
                                            :value="minute"
                                        >
                                            {{ minute }}
                                        </NativeSelectOption>
                                    </NativeSelect>
                                    <Button
                                        v-if="form.time_hour && canWork"
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        data-testid="plan-item-time-clear"
                                        @click="clearTime"
                                    >
                                        {{
                                            $t('socialhq_plan.sheet.clear_time')
                                        }}
                                    </Button>
                                </div>
                                <p
                                    id="plan-item-time-help"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{
                                        $t('socialhq_plan.sheet.time_help', {
                                            place: placeOfZone(timeZone),
                                        })
                                    }}
                                    <template v-if="viewerTime">
                                        {{
                                            $t(
                                                'socialhq_plan.sheet.time_viewer',
                                                {
                                                    time: viewerTime,
                                                    place: placeOfZone(
                                                        userTimezone,
                                                    ),
                                                },
                                            )
                                        }}
                                    </template>
                                </p>
                                <p
                                    v-if="timeError"
                                    class="text-sm text-destructive"
                                >
                                    {{ timeError }}
                                </p>
                            </fieldset>

                            <div class="col-span-2 flex flex-col gap-2">
                                <Label for="plan-item-channel">{{
                                    $t('socialhq_plan.sheet.channel')
                                }}</Label>
                                <NativeSelect
                                    id="plan-item-channel"
                                    v-model="form.social_account_id"
                                    data-testid="plan-item-channel"
                                >
                                    <NativeSelectOption
                                        v-for="option in channelOptions"
                                        :key="option.value"
                                        :value="option.value"
                                    >
                                        {{ option.label }}
                                    </NativeSelectOption>
                                </NativeSelect>
                                <p
                                    v-if="form.errors.social_account_id"
                                    class="text-sm text-destructive"
                                >
                                    {{ form.errors.social_account_id }}
                                </p>
                            </div>

                            <div class="flex flex-col gap-2">
                                <Label for="plan-item-format">{{
                                    $t('socialhq_plan.sheet.format')
                                }}</Label>
                                <NativeSelect
                                    id="plan-item-format"
                                    v-model="form.content_type"
                                    data-testid="plan-item-format"
                                >
                                    <NativeSelectOption
                                        v-for="type in contentTypes"
                                        :key="type.value"
                                        :value="type.value"
                                    >
                                        {{ type.label }}
                                    </NativeSelectOption>
                                </NativeSelect>
                                <p
                                    v-if="form.errors.content_type"
                                    class="text-sm text-destructive"
                                >
                                    {{ form.errors.content_type }}
                                </p>
                            </div>

                            <div class="flex flex-col gap-2">
                                <Label for="plan-item-creative">{{
                                    $t('socialhq_plan.sheet.creative')
                                }}</Label>
                                <NativeSelect
                                    id="plan-item-creative"
                                    v-model="form.creative"
                                    data-testid="plan-item-creative"
                                >
                                    <NativeSelectOption
                                        v-for="creative in creatives"
                                        :key="creative"
                                        :value="creative"
                                    >
                                        {{
                                            $t(
                                                `socialhq_plan.creative.${creative}`,
                                            )
                                        }}
                                    </NativeSelectOption>
                                </NativeSelect>
                                <p
                                    v-if="form.errors.creative"
                                    class="text-sm text-destructive"
                                >
                                    {{ form.errors.creative }}
                                </p>
                            </div>

                            <div class="flex flex-col gap-2">
                                <Label for="plan-item-pillar">{{
                                    $t('socialhq_plan.sheet.pillar')
                                }}</Label>
                                <NativeSelect
                                    id="plan-item-pillar"
                                    v-model="form.pillar"
                                    data-testid="plan-item-pillar"
                                >
                                    <NativeSelectOption value="">{{
                                        $t('socialhq_plan.sheet.none')
                                    }}</NativeSelectOption>
                                    <NativeSelectOption
                                        v-for="pillar in pillarOptions"
                                        :key="pillar"
                                        :value="pillar"
                                    >
                                        {{ pillar }}
                                    </NativeSelectOption>
                                </NativeSelect>
                                <p
                                    v-if="form.errors.pillar"
                                    class="text-sm text-destructive"
                                >
                                    {{ form.errors.pillar }}
                                </p>
                            </div>

                            <div class="flex flex-col gap-2">
                                <Label for="plan-item-owner">{{
                                    $t('socialhq_plan.sheet.owner')
                                }}</Label>
                                <NativeSelect
                                    id="plan-item-owner"
                                    v-model="form.owner_id"
                                    data-testid="plan-item-owner"
                                >
                                    <NativeSelectOption value="">{{
                                        $t('socialhq_plan.sheet.nobody')
                                    }}</NativeSelectOption>
                                    <NativeSelectOption
                                        v-for="owner in ownerChoices"
                                        :key="owner.id"
                                        :value="owner.id"
                                    >
                                        {{ owner.name }}
                                    </NativeSelectOption>
                                </NativeSelect>
                                <p
                                    v-if="form.errors.owner_id"
                                    class="text-sm text-destructive"
                                >
                                    {{ form.errors.owner_id }}
                                </p>
                            </div>

                            <div class="col-span-2 flex flex-col gap-2">
                                <Label for="plan-item-event">{{
                                    $t('socialhq_plan.sheet.event')
                                }}</Label>
                                <NativeSelect
                                    id="plan-item-event"
                                    v-model="form.event_id"
                                    data-testid="plan-item-event"
                                >
                                    <NativeSelectOption value="">{{
                                        $t('socialhq_plan.sheet.no_event')
                                    }}</NativeSelectOption>
                                    <NativeSelectOption
                                        v-for="event in events"
                                        :key="event.id"
                                        :value="eventOptionValue(event)"
                                    >
                                        {{
                                            event.confirmed
                                                ? event.name
                                                : $t(
                                                      'socialhq_plan.sheet.event_needs_check',
                                                      { name: event.name },
                                                  )
                                        }}
                                    </NativeSelectOption>
                                </NativeSelect>
                                <p
                                    v-if="form.errors.event_id"
                                    class="text-sm text-destructive"
                                >
                                    {{ form.errors.event_id }}
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-col gap-2">
                            <Label for="plan-item-objective">{{
                                $t('socialhq_plan.sheet.objective')
                            }}</Label>
                            <Textarea
                                id="plan-item-objective"
                                v-model="form.objective"
                                rows="2"
                                :placeholder="
                                    $t(
                                        'socialhq_plan.sheet.objective_placeholder',
                                    )
                                "
                                data-testid="plan-item-objective"
                            />
                            <p
                                v-if="form.errors.objective"
                                class="text-sm text-destructive"
                            >
                                {{ form.errors.objective }}
                            </p>
                        </div>

                        <div class="flex flex-col gap-2">
                            <Label for="plan-item-angle">{{
                                $t('socialhq_plan.sheet.angle')
                            }}</Label>
                            <Textarea
                                id="plan-item-angle"
                                v-model="form.angle"
                                rows="4"
                                :placeholder="
                                    $t('socialhq_plan.sheet.angle_placeholder')
                                "
                                data-testid="plan-item-angle"
                            />
                            <p
                                v-if="form.errors.angle"
                                class="text-sm text-destructive"
                            >
                                {{ form.errors.angle }}
                            </p>
                            <UnsupportedDetailsNote
                                v-if="
                                    item && item.unsupported_details.length > 0
                                "
                                :details="item.unsupported_details"
                                :title="$t('socialhq_plan.unsupported.title')"
                                :body="$t('socialhq_plan.unsupported.body')"
                                data-testid="plan-item-unsupported"
                            />
                        </div>
                    </fieldset>
                </form>

                <SheetFooter
                    v-if="canWork"
                    class="flex-row flex-wrap items-center gap-2 border-t border-border px-5 py-3"
                >
                    <Button
                        type="button"
                        variant="outline"
                        data-testid="plan-item-cancel"
                        @click="close"
                    >
                        {{ $t('socialhq_plan.sheet.cancel') }}
                    </Button>
                    <template v-if="item">
                        <Button
                            type="button"
                            variant="ghost"
                            :loading="statusProcessing"
                            data-testid="plan-item-toggle-drop"
                            @click="toggleDropped"
                        >
                            <IconArrowBackUp
                                v-if="item.status === 'dropped'"
                                class="size-4"
                            />
                            <IconX v-else class="size-4" />
                            {{
                                item.status === 'dropped'
                                    ? $t('socialhq_plan.item.restore')
                                    : $t('socialhq_plan.item.drop')
                            }}
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            class="text-destructive-text hover:text-destructive-text"
                            data-testid="plan-item-delete"
                            @click="askDelete"
                        >
                            {{ $t('socialhq_plan.item.delete') }}
                        </Button>
                    </template>
                    <Button
                        type="submit"
                        form="plan-item-form"
                        class="ms-auto"
                        :loading="form.processing"
                        data-testid="plan-item-save"
                    >
                        {{
                            isNew
                                ? $t('socialhq_plan.sheet.add')
                                : $t('socialhq_plan.sheet.save')
                        }}
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>

        <ConfirmDeleteModal
            ref="confirmDelete"
            :title="$t('socialhq_plan.delete.title')"
            :description="$t('socialhq_plan.delete.description')"
            :action="$t('socialhq_plan.item.delete')"
            :cancel="$t('socialhq_plan.sheet.cancel')"
            @deleted="close"
        />
    </div>
</template>
