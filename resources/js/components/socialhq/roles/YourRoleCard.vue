<script setup lang="ts">
import {
    IconCheck,
    IconCrown,
    IconShieldCheck,
    IconX,
} from '@tabler/icons-vue';
import { computed } from 'vue';

import RoleLine from '@/components/socialhq/roles/RoleLine.vue';
import { roleSummary } from '@/components/socialhq/roles/roles';
import { useYourRole } from '@/composables/useYourRole';

/**
 * Settings › Profile: "Your role in <brand>", read-only, with what it allows
 * in short (the role editor's list) and who changes it (roles audit UX-1,
 * R-13). Matches the welcome card of the approved onboarding mockup.
 */
const yours = useYourRole();
const summary = computed(() => roleSummary(yours.permissions.value));
</script>

<template>
    <section
        v-if="yours.workspace.value && yours.shown.value"
        class="flex flex-col gap-4 rounded-xl border border-primary-strong/30 bg-primary-subtle/40 p-4"
        aria-labelledby="your-role-title"
        data-testid="profile-your-role"
    >
        <div class="flex items-start gap-3">
            <span
                class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-primary-strong text-white"
                aria-hidden="true"
            >
                <IconCrown v-if="yours.isOwner.value" class="size-5" />
                <IconShieldCheck v-else class="size-5" />
            </span>
            <div class="min-w-0">
                <h2
                    id="your-role-title"
                    class="text-xs font-medium text-muted-foreground"
                >
                    {{
                        $t('socialhq_roles.yours.title', {
                            workspace: yours.workspace.value.name,
                        })
                    }}
                </h2>
                <p
                    class="text-base font-emphasis text-foreground"
                    data-testid="profile-your-role-name"
                >
                    {{
                        yours.role.value?.name ??
                        $t('socialhq_roles.yours.owner')
                    }}
                </p>
                <p class="text-[13px] text-muted-foreground">
                    <template v-if="yours.isOwner.value">{{
                        $t('socialhq_roles.yours.owner_line')
                    }}</template>
                    <RoleLine
                        v-else
                        :description="yours.role.value?.description"
                        :permissions="yours.permissions.value"
                        data-testid="profile-your-role-line"
                    />
                </p>
            </div>
        </div>

        <div
            v-if="!yours.isOwner.value"
            class="rounded-lg bg-card p-3"
            data-testid="profile-your-role-summary"
        >
            <p
                class="text-xs font-medium tracking-wide text-muted-foreground uppercase"
            >
                {{ $t('socialhq_roles.editor.summary.title') }}
            </p>
            <ul
                class="mt-2 flex flex-col gap-1.5"
                :aria-label="$t('socialhq_roles.editor.summary.can_label')"
            >
                <li
                    v-for="key in summary.can"
                    :key="key"
                    class="flex gap-2 text-[13px]"
                >
                    <IconCheck
                        class="mt-0.5 size-3.5 shrink-0 text-success-text"
                        aria-hidden="true"
                    />
                    {{ $t(key) }}
                </li>
            </ul>
            <ul
                v-if="summary.cannot.length"
                class="mt-2 flex flex-col gap-1.5 border-t border-border pt-2"
                :aria-label="$t('socialhq_roles.editor.summary.cannot_label')"
            >
                <li
                    v-for="key in summary.cannot"
                    :key="key"
                    class="flex gap-2 text-[13px] text-muted-foreground"
                >
                    <IconX
                        class="mt-0.5 size-3.5 shrink-0"
                        aria-hidden="true"
                    />
                    {{ $t(key) }}
                </li>
            </ul>
        </div>

        <p
            class="text-[13px] text-muted-foreground"
            data-testid="profile-your-role-ask"
        >
            <template v-if="yours.isOwner.value">{{
                $t('socialhq_roles.yours.owner_hint')
            }}</template>
            <template v-else-if="yours.ownerName.value">{{
                $t('socialhq_roles.yours.ask', {
                    owner: yours.ownerName.value,
                })
            }}</template>
            <template v-else>{{
                $t('socialhq_roles.yours.ask_unnamed')
            }}</template>
        </p>
    </section>
</template>
