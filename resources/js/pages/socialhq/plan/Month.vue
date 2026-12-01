<script setup lang="ts">
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import {
    IconAdjustmentsHorizontal,
    IconCalendarPlus,
    IconChecks,
    IconCircleCheck,
    IconList,
    IconPlug,
    IconPlus,
    IconSend,
    IconSparkles,
} from '@tabler/icons-vue';
import { useDebounceFn } from '@vueuse/core';
import { computed, onMounted, ref, useTemplateRef, watch } from 'vue';

import EmptyState from '@/components/EmptyState.vue';
import { localizedDay } from '@/components/socialhq/localizedDay';
import { takeHistoryRestore } from '@/components/socialhq/plan/historyRestore';
import ItemPostsChoiceDialog from '@/components/socialhq/plan/ItemPostsChoiceDialog.vue';
import PlanBrandSettingsDialog from '@/components/socialhq/plan/PlanBrandSettingsDialog.vue';
import PlanGenerateDialog from '@/components/socialhq/plan/PlanGenerateDialog.vue';
import PlanGenerationPanel from '@/components/socialhq/plan/PlanGenerationPanel.vue';
import PlanHeader from '@/components/socialhq/plan/PlanHeader.vue';
import PlanItemSheet from '@/components/socialhq/plan/PlanItemSheet.vue';
import PlanListView from '@/components/socialhq/plan/PlanListView.vue';
import PlanMonthGrid from '@/components/socialhq/plan/PlanMonthGrid.vue';
import PlanMonthSwitcher from '@/components/socialhq/plan/PlanMonthSwitcher.vue';
import {
    toastFirstError,
    toastRequestFailed,
} from '@/components/socialhq/plan/planRequests';
import PlanSummaryStrip from '@/components/socialhq/plan/PlanSummaryStrip.vue';
import PlanTabs from '@/components/socialhq/plan/PlanTabs.vue';
import PlanViewToggle, {
    type PlanView,
} from '@/components/socialhq/plan/PlanViewToggle.vue';
import PlanWhatWorkedPanel from '@/components/socialhq/plan/PlanWhatWorkedPanel.vue';
import { askPostsChoice } from '@/components/socialhq/plan/postsChoice';
import type {
    PlanAudience,
    PlanChannel,
    PlanData,
    PlanEvent,
    PlanGenerateOptions,
    PlanItem,
    PlanLookups,
    PlanMonthAbilities,
    PlanOwner,
    WhatWorked,
} from '@/components/socialhq/plan/types';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useWorkspaceEcho } from '@/composables/echo/useWorkspaceEcho';
import { useAtLeastBreakpoint } from '@/composables/useBreakpoint';
import { useWorkspaceAbilities } from '@/composables/useWorkspaceAbilities';
import AppLayout from '@/layouts/AppLayout.vue';
import { channels as channelsSettings } from '@/routes/app/workspace';
import {
    approve as approvePlan,
    show as showPlan,
    submit as submitPlan,
} from '@/routes/socialhq/plan';
import {
    accept as acceptItem,
    drop as dropItem,
    restore as restoreItem,
} from '@/routes/socialhq/plan/items';
import { accept as acceptSuggestions } from '@/routes/socialhq/plan/suggestions';

const props = defineProps<{
    month: string;
    /** Months with a review or change request waiting for the viewer. */
    waitingMonths: string[];
    today: string;
    plan: PlanData | null;
    items: PlanItem[];
    events: PlanEvent[];
    planChannels: PlanChannel[];
    owners: PlanOwner[];
    pillars: string[];
    cadence: Record<string, number | null>;
    creatives: string[];
    abilities: PlanMonthAbilities;
    ai: { available: boolean; hourlyLimit: number };
    audience: PlanAudience;
    generateDefaults: PlanGenerateOptions;
    whatWorked?: WhatWorked;
}>();

const { canManageAccounts } = useWorkspaceAbilities();

const VIEW_STORAGE_KEY = 'socialhq.plan.view';

const readView = (): PlanView => {
    try {
        return window.localStorage.getItem(VIEW_STORAGE_KEY) === 'list'
            ? 'list'
            : 'grid';
    } catch {
        return 'grid';
    }
};

const view = ref<PlanView>(readView());

watch(view, (next) => {
    try {
        window.localStorage.setItem(VIEW_STORAGE_KEY, next);
    } catch {
        // Storage blocked: the choice lasts until the page is left.
    }
});

/** The grid/list switch sits in the tab bar on md+, next to the month switcher below. */
const isDesktop = useAtLeastBreakpoint('md');

const monthLabel = computed(() =>
    localizedDay(`${props.month}-01`).format('MMMM YYYY'),
);

const lookups = computed<PlanLookups>(() => ({
    channels: Object.fromEntries(
        props.planChannels.map((channel) => [channel.id, channel]),
    ),
    owners: Object.fromEntries(props.owners.map((owner) => [owner.id, owner])),
    events: Object.fromEntries(
        props.events.flatMap((event) => event.ids.map((id) => [id, event])),
    ),
    pillars: props.pillars,
}));

const suggestions = computed(() =>
    props.items.filter((item) => item.status === 'suggested'),
);
/**
 * Suggestions still to decide. One on a day already gone can't be accepted,
 * so it neither holds back approval nor counts in "Accept all".
 */
const openSuggestions = computed(() =>
    suggestions.value.filter((item) => item.scheduled_on >= props.today),
);
const plannedCount = computed(
    () => props.items.filter((item) => item.status === 'planned').length,
);
const hasChannels = computed(() => props.planChannels.length > 0);
const isEmpty = computed(
    () => props.items.filter((item) => item.status !== 'dropped').length === 0,
);
const status = computed(() => props.plan?.status ?? 'draft');
const isGenerating = computed(
    () => props.plan?.generation.status === 'running',
);

const STATUS_BADGE: Record<string, 'secondary' | 'info' | 'success'> = {
    draft: 'secondary',
    in_review: 'info',
    approved: 'success',
};

const canSubmit = computed(
    () =>
        props.abilities.canManage &&
        status.value === 'draft' &&
        plannedCount.value > 0,
);
const canShowApprove = computed(
    () =>
        props.abilities.canApprove &&
        status.value !== 'approved' &&
        plannedCount.value > 0,
);
/** Why Approve is disabled, as a lang key resolved in the template; null when it isn't. */
const approveBlockedKey = computed<string | null>(() => {
    // Someone else approves a plan you sent (owner decision 2026-12-01).
    if (props.abilities.ownPlan) {
        return 'socialhq_roles.denied.plan.approve_own';
    }

    if (isGenerating.value) {
        return 'socialhq_plan.review.approve_generating';
    }

    return openSuggestions.value.length > 0
        ? 'socialhq_plan.review.approve_blocked'
        : null;
});
const approveBlocked = computed(() => approveBlockedKey.value !== null);

/* Polling while the AI drafts the month. */
const { start: startPolling, stop: stopPolling } = usePoll(
    3000,
    { only: ['plan', 'items'] },
    { autoStart: false },
);

watch(
    isGenerating,
    (running) => {
        if (running) {
            startPolling();
        } else {
            stopPolling();
        }
    },
    { immediate: true },
);

/*
 * Fresh plan (QA 2026-11-18, item 8): after Back the page asks the server
 * again, and a change made elsewhere (another person, another tab, a post
 * saved from an item) reloads the month.
 */
const refreshPlan = (): void => {
    router.reload({ only: ['plan', 'items', 'waitingMonths'] });
};
const refreshPlanSoon = useDebounceFn(refreshPlan, 500);

onMounted(() => {
    if (takeHistoryRestore()) {
        refreshPlan();
    }
});

useWorkspaceEcho<{ month: string }>('.shq.plan.changed', ({ month }) => {
    if (month === props.month) {
        refreshPlanSoon();
    }
});
useWorkspaceEcho(
    ['.post.created', '.post.deleted', '.post.platform.status.updated'],
    refreshPlanSoon,
);

/* Writes. */
const busyItemId = ref<number | null>(null);
const reviewProcessing = ref(false);
const acceptAllProcessing = ref(false);

const writeOptions = {
    preserveScroll: true,
    preserveState: true,
    onError: toastFirstError,
    onHttpException: toastRequestFailed,
};

const itemWrite = (
    item: PlanItem,
    url: string,
    data: Record<string, string> = {},
): void => {
    router.post(url, data, {
        ...writeOptions,
        onStart: () => {
            busyItemId.value = item.id;
        },
        onFinish: () => {
            busyItemId.value = null;
        },
    });
};

const acceptOne = (item: PlanItem): void =>
    itemWrite(item, acceptItem.url(item.id));

/** An item whose post will still go out asks first what happens to that post. */
const dropOne = async (item: PlanItem): Promise<void> => {
    if (item.upcoming_posts.length === 0) {
        itemWrite(item, dropItem.url(item.id));

        return;
    }

    const choice = await askPostsChoice('drop', item.upcoming_posts);

    if (choice) {
        itemWrite(item, dropItem.url(item.id), { posts: choice });
    }
};

const restoreOne = (item: PlanItem): void =>
    itemWrite(item, restoreItem.url(item.id));

const acceptAll = (): void => {
    router.post(
        acceptSuggestions.url(props.month),
        {},
        {
            ...writeOptions,
            onStart: () => {
                acceptAllProcessing.value = true;
            },
            onFinish: () => {
                acceptAllProcessing.value = false;
            },
        },
    );
};

const reviewWrite = (url: string): void => {
    router.post(
        url,
        {},
        {
            ...writeOptions,
            onStart: () => {
                reviewProcessing.value = true;
            },
            onFinish: () => {
                reviewProcessing.value = false;
            },
        },
    );
};

const sendForReview = (): void => reviewWrite(submitPlan.url(props.month));

const approve = (): void => {
    if (!approveBlocked.value) {
        reviewWrite(approvePlan.url(props.month));
    }
};

const goToMonth = (month: string): void => {
    router.visit(showPlan.url(month), { preserveScroll: false });
};

/* Sheet, dialogs. */
const sheetOpen = ref(false);
const sheetItemId = ref<number | null>(null);
const sheetDay = ref<string | null>(null);
const sheetItem = computed(
    () => props.items.find((item) => item.id === sheetItemId.value) ?? null,
);

const sheet = useTemplateRef<InstanceType<typeof PlanItemSheet>>('sheet');

/** Another card or day while the sheet is open waits for its unsaved changes. */
const showInSheet = (itemId: number | null, day: string | null): void => {
    const apply = (): void => {
        sheetItemId.value = itemId;
        sheetDay.value = day;
        sheetOpen.value = true;
    };

    if (sheet.value) {
        sheet.value.switchTo(apply);
    } else {
        apply();
    }
};

const openItem = (item: PlanItem): void => showInSheet(item.id, null);

const addItemOn = (day: string | null): void => showInSheet(null, day);

const addItem = (): void =>
    addItemOn(props.today.startsWith(props.month) ? props.today : null);

const generateOpen = ref(false);
const openGenerate = (): void => {
    generateOpen.value = true;
};

const brandSettingsOpen = ref(false);
const openBrandSettings = (): void => {
    brandSettingsOpen.value = true;
};
</script>

<template>
    <Head :title="`${$t('socialhq_plan.tabs.plan')} · ${monthLabel}`" />

    <AppLayout full-width>
        <template #header>
            <PlanHeader />
        </template>

        <template #header-actions>
            <div class="flex items-center gap-2">
                <Tooltip v-if="abilities.canManageBrand" :delay-duration="200">
                    <TooltipTrigger as-child>
                        <Button
                            variant="ghost"
                            size="icon"
                            :aria-label="
                                $t('socialhq_plan.actions.brand_settings')
                            "
                            data-testid="plan-brand-settings"
                            @click="openBrandSettings"
                        >
                            <IconAdjustmentsHorizontal class="size-4" />
                        </Button>
                    </TooltipTrigger>
                    <TooltipContent>{{
                        $t('socialhq_plan.actions.brand_settings')
                    }}</TooltipContent>
                </Tooltip>
                <Button
                    v-if="abilities.canGenerate && hasChannels"
                    variant="outline"
                    class="max-sm:w-8 max-sm:px-0"
                    :disabled="isGenerating"
                    :aria-label="$t('socialhq_plan.actions.generate')"
                    data-testid="plan-generate"
                    @click="openGenerate"
                >
                    <IconSparkles class="size-4" />
                    <span class="max-sm:sr-only">{{
                        $t('socialhq_plan.actions.generate')
                    }}</span>
                </Button>
                <Button
                    v-if="abilities.canManage && hasChannels"
                    class="max-sm:w-8 max-sm:px-0"
                    :aria-label="$t('socialhq_plan.actions.add_item')"
                    data-testid="plan-add-item"
                    data-plan-board
                    @click="addItem"
                >
                    <IconPlus class="size-4" />
                    <span class="max-sm:sr-only">{{
                        $t('socialhq_plan.actions.add_item')
                    }}</span>
                </Button>
            </div>
        </template>

        <div class="flex shrink-0 grow flex-col">
            <PlanTabs active="plan">
                <template v-if="hasChannels && isDesktop" #filters>
                    <PlanViewToggle v-model="view" />
                </template>
            </PlanTabs>

            <div
                class="mx-4 mt-2 flex min-h-12 shrink-0 flex-wrap items-center gap-x-3 gap-y-2 py-1 md:mx-8"
                data-testid="plan-toolbar"
            >
                <PlanMonthSwitcher
                    :month="month"
                    :today="today"
                    :waiting="waitingMonths"
                    @go="goToMonth"
                />
                <PlanViewToggle
                    v-if="hasChannels && !isDesktop"
                    v-model="view"
                />
                <Badge
                    :variant="STATUS_BADGE[status]"
                    class="h-6 px-2"
                    data-testid="plan-status"
                >
                    {{ $t(`socialhq_plan.status.${status}`) }}
                </Badge>

                <div class="ms-auto flex flex-wrap items-center gap-2">
                    <p
                        v-if="!ai.available && abilities.canManageBrand"
                        class="text-xs text-muted-foreground"
                        data-testid="plan-ai-off"
                    >
                        {{ $t('socialhq_plan.ai_off') }}
                    </p>
                    <p
                        v-if="status === 'approved' && plan?.approver"
                        class="flex items-center gap-1 text-sm text-muted-foreground"
                    >
                        <IconCircleCheck
                            class="size-4 text-success"
                            aria-hidden="true"
                        />
                        {{
                            $t('socialhq_plan.review.approved_by', {
                                name: plan.approver,
                            })
                        }}
                    </p>
                    <p
                        v-else-if="
                            status === 'in_review' && !abilities.canApprove
                        "
                        class="text-sm text-muted-foreground"
                        data-testid="plan-waiting-approval"
                    >
                        {{ $t('socialhq_plan.review.waiting') }}
                    </p>
                    <Button
                        v-if="canSubmit"
                        variant="outline"
                        :loading="reviewProcessing"
                        data-testid="plan-submit"
                        @click="sendForReview"
                    >
                        <IconSend class="size-4" />
                        {{ $t('socialhq_plan.actions.submit') }}
                    </Button>
                    <Tooltip v-if="canShowApprove" :delay-duration="100">
                        <TooltipTrigger as-child>
                            <span
                                :aria-describedby="
                                    approveBlocked
                                        ? 'plan-approve-blocked'
                                        : undefined
                                "
                            >
                                <Button
                                    :disabled="approveBlocked"
                                    :loading="reviewProcessing"
                                    data-testid="plan-approve"
                                    @click="approve"
                                >
                                    <IconCircleCheck class="size-4" />
                                    {{ $t('socialhq_plan.actions.approve') }}
                                </Button>
                            </span>
                        </TooltipTrigger>
                        <TooltipContent v-if="approveBlockedKey">
                            {{ $t(approveBlockedKey) }}
                        </TooltipContent>
                    </Tooltip>
                    <span
                        v-if="canShowApprove && approveBlockedKey"
                        id="plan-approve-blocked"
                        class="sr-only"
                        data-testid="plan-approve-blocked"
                        >{{ $t(approveBlockedKey) }}</span
                    >
                </div>
            </div>

            <EmptyState
                v-if="!hasChannels"
                :icon="IconPlug"
                :title="$t('socialhq_plan.empty.no_channels_title')"
                :description="
                    canManageAccounts
                        ? $t('socialhq_plan.empty.no_channels_body')
                        : $t('socialhq_plan.empty.no_channels_member')
                "
                data-testid="plan-empty-channels"
            >
                <!-- Roles review S3: connecting is "Manage channels", not brand editing. -->
                <template v-if="canManageAccounts" #action>
                    <Button as-child>
                        <Link :href="channelsSettings.url()">
                            {{ $t('socialhq_plan.empty.connect') }}
                        </Link>
                    </Button>
                </template>
            </EmptyState>

            <div
                v-else
                class="mx-4 mb-4 flex shrink-0 grow flex-col gap-3 md:mx-8 md:mb-6"
            >
                <PlanGenerationPanel
                    :plan="plan"
                    :month-label="monthLabel"
                    :can-generate="abilities.canGenerate"
                    @retry="openGenerate"
                />

                <div
                    v-if="!abilities.canManage"
                    class="rounded-xl border border-border-strong bg-card px-4 py-3 text-sm text-muted-foreground"
                    data-testid="plan-read-only"
                >
                    {{
                        $t(
                            abilities.canWork
                                ? 'socialhq_plan.read_only_worker'
                                : 'socialhq_plan.read_only',
                        )
                    }}
                </div>

                <div
                    v-if="isEmpty && !isGenerating"
                    class="flex flex-col gap-3 rounded-xl border border-dashed border-border-strong bg-card px-4 py-4 sm:flex-row sm:items-center"
                    data-testid="plan-empty"
                >
                    <IconCalendarPlus
                        class="size-6 shrink-0 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-medium text-foreground">
                            {{
                                $t('socialhq_plan.empty.no_plan_title', {
                                    month: monthLabel,
                                })
                            }}
                        </p>
                        <!-- Someone who can't add items is told who does (roles audit UX-3). -->
                        <p
                            class="text-sm text-muted-foreground"
                            data-testid="plan-empty-body"
                        >
                            {{
                                !abilities.canManage
                                    ? $t(
                                          'socialhq_plan.empty.no_plan_body_member',
                                      )
                                    : abilities.canGenerate
                                      ? $t('socialhq_plan.empty.no_plan_body')
                                      : $t(
                                            'socialhq_plan.empty.no_plan_body_manual',
                                        )
                            }}
                        </p>
                    </div>
                    <div v-if="abilities.canManage" class="flex gap-2">
                        <Button
                            variant="outline"
                            data-testid="plan-empty-add"
                            data-plan-board
                            @click="addItem"
                        >
                            <IconPlus class="size-4" />
                            {{ $t('socialhq_plan.actions.add_item') }}
                        </Button>
                        <Button
                            v-if="abilities.canGenerate"
                            data-testid="plan-empty-generate"
                            @click="openGenerate"
                        >
                            <IconSparkles class="size-4" />
                            {{ $t('socialhq_plan.actions.generate') }}
                        </Button>
                    </div>
                </div>

                <div
                    v-if="openSuggestions.length"
                    class="flex flex-wrap items-center gap-3 rounded-xl border border-dashed border-primary/50 bg-primary-subtle/40 px-4 py-2.5"
                    data-testid="plan-suggestions-bar"
                >
                    <IconSparkles
                        class="size-4 shrink-0 text-primary-text"
                        aria-hidden="true"
                    />
                    <p
                        class="min-w-0 flex-1 text-sm text-foreground"
                        data-testid="plan-suggestions-text"
                    >
                        <!-- Only plan managers accept or drop suggestions; everyone else reads who does (roles audit UX-3). -->
                        {{
                            abilities.canManage
                                ? $t('socialhq_plan.suggestions.open', {
                                      count: String(openSuggestions.length),
                                  })
                                : $tChoice(
                                      'socialhq_plan.suggestions.open_member',
                                      openSuggestions.length,
                                      {
                                          count: String(openSuggestions.length),
                                      },
                                  )
                        }}
                    </p>
                    <Button
                        v-if="abilities.canManage"
                        size="sm"
                        variant="outline"
                        :loading="acceptAllProcessing"
                        data-testid="plan-accept-all"
                        @click="acceptAll"
                    >
                        <IconChecks class="size-4" />
                        {{ $t('socialhq_plan.suggestions.accept_all') }}
                    </Button>
                </div>

                <PlanSummaryStrip
                    v-if="!isEmpty"
                    :month="month"
                    :items="items"
                    :events="events"
                    :channels="planChannels"
                    :pillars="pillars"
                    :cadence="cadence"
                />

                <PlanWhatWorkedPanel :what-worked="whatWorked" />

                <!--
                    Grid and list grow with their content and the page scrolls, so the
                    summary and "What worked" scroll away while the header rows stick.
                    overflow-clip, not hidden: hidden would make the card the sticky
                    headers' scroller.
                -->
                <div
                    class="flex min-h-[28rem] shrink-0 grow flex-col overflow-clip rounded-xl border border-border-strong bg-card"
                    :aria-busy="isGenerating || undefined"
                    data-plan-board
                >
                    <PlanMonthGrid
                        v-if="view === 'grid'"
                        :month="month"
                        :today="today"
                        :items="items"
                        :events="events"
                        :lookups="lookups"
                        :can-work="abilities.canManage"
                        :busy-item-id="busyItemId"
                        @open="openItem"
                        @accept="acceptOne"
                        @drop="dropOne"
                        @add="addItemOn"
                    />
                    <template v-else>
                        <PlanListView
                            v-if="items.length"
                            :items="items"
                            :lookups="lookups"
                            :can-work="abilities.canManage"
                            :busy-item-id="busyItemId"
                            @open="openItem"
                            @accept="acceptOne"
                            @drop="dropOne"
                            @restore="restoreOne"
                        />
                        <EmptyState
                            v-else
                            :icon="IconList"
                            :title="
                                $t('socialhq_plan.empty.list_title', {
                                    month: monthLabel,
                                })
                            "
                        />
                    </template>
                </div>
            </div>
        </div>
    </AppLayout>

    <PlanItemSheet
        ref="sheet"
        v-model:open="sheetOpen"
        :item="sheetItem"
        :item-id="sheetItemId"
        :default-day="sheetDay"
        :month="month"
        :channels="planChannels"
        :events="events"
        :owners="owners"
        :pillars="pillars"
        :creatives="creatives"
        :can-work="abilities.canManage"
        :main-timezone="audience.mainTimezone"
    />

    <ItemPostsChoiceDialog />

    <PlanGenerateDialog
        v-if="abilities.canGenerate"
        v-model:open="generateOpen"
        :month="month"
        :month-label="monthLabel"
        :today="today"
        :has-suggestions="suggestions.length > 0"
        :hourly-limit="ai.hourlyLimit"
        :defaults="generateDefaults"
        :audience="audience"
        :unconfirmed-events="events.filter((event) => !event.confirmed).length"
        :channels="planChannels"
        :cadence="cadence"
    />

    <PlanBrandSettingsDialog
        v-if="abilities.canManageBrand"
        v-model:open="brandSettingsOpen"
        :pillars="pillars"
        :cadence="cadence"
        :channels="planChannels"
    />
</template>
