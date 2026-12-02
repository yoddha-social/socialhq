<script setup lang="ts">
import { IconLock } from '@tabler/icons-vue';
import { computed, nextTick, ref } from 'vue';

import RoleBadges from '@/components/socialhq/roles/RoleBadges.vue';
import RoleLine from '@/components/socialhq/roles/RoleLine.vue';
import type { CompanyRole } from '@/components/socialhq/roles/roles';

const props = defineProps<{
    roles: CompanyRole[];
    /** Whether the viewer may give this role (dimmed and not selectable otherwise). */
    available: (role: CompanyRole) => boolean;
    labelledBy?: string;
}>();

const selected = defineModel<string | null>({ required: true });

const buttons = ref<HTMLButtonElement[]>([]);

const choose = (role: CompanyRole): void => {
    if (props.available(role)) {
        selected.value = role.id;
    }
};

/**
 * A radio group has one tab stop (roles audit UX-12): the picked role, or
 * the first one that may be given.
 */
const tabStop = computed(
    () =>
        props.roles.find(
            (role) => role.id === selected.value && props.available(role),
        )?.id ?? props.roles.find((role) => props.available(role))?.id,
);

/** Arrow keys move to the next role that may be given and pick it, as radios do; Home and End go to the ends. */
const moveFrom = (index: number, event: KeyboardEvent): void => {
    const keys: Record<string, number> = {
        ArrowDown: 1,
        ArrowRight: 1,
        ArrowUp: -1,
        ArrowLeft: -1,
    };
    const choices = props.roles
        .map((role, position) => ({ role, position }))
        .filter(({ role }) => props.available(role));

    if (choices.length === 0) {
        return;
    }

    let target: { role: CompanyRole; position: number } | undefined;

    if (event.key === 'Home') {
        target = choices[0];
    } else if (event.key === 'End') {
        target = choices[choices.length - 1];
    } else if (event.key in keys) {
        const step = keys[event.key];
        const current = choices.findIndex(
            (choice) => choice.position === index,
        );
        const from =
            current === -1 ? (step > 0 ? -1 : choices.length) : current;

        target =
            choices[(from + step + choices.length) % choices.length] ??
            choices[0];
    } else {
        return;
    }

    event.preventDefault();
    choose(target.role);
    void nextTick(() => buttons.value[target.position]?.focus());
};

const setButton = (index: number, el: unknown): void => {
    if (el instanceof HTMLButtonElement) {
        buttons.value[index] = el;
    }
};
</script>

<template>
    <div
        role="radiogroup"
        class="flex flex-col gap-1.5"
        :aria-labelledby="labelledBy"
        data-testid="role-choice-list"
    >
        <button
            v-for="(role, index) in roles"
            :key="role.id"
            :ref="(el) => setButton(index, el)"
            type="button"
            role="radio"
            :aria-checked="selected === role.id"
            :aria-disabled="!available(role)"
            :aria-describedby="
                available(role) ? undefined : `role-choice-above-${role.id}`
            "
            :tabindex="role.id === tabStop ? 0 : -1"
            class="flex items-start gap-3 rounded-lg border px-3 py-2.5 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            :class="[
                selected === role.id
                    ? 'border-primary-text bg-primary-subtle/40'
                    : 'border-border',
                available(role) ? 'hover:bg-accent' : 'cursor-not-allowed',
            ]"
            :data-testid="`role-choice-${role.key ?? role.id}`"
            @click="choose(role)"
            @keydown="moveFrom(index, $event)"
        >
            <span
                class="mt-0.5 inline-flex size-4 shrink-0 items-center justify-center rounded-full border"
                :class="[
                    selected === role.id
                        ? 'border-primary-text'
                        : 'border-input',
                    available(role) ? '' : 'opacity-50',
                ]"
            >
                <span
                    v-if="selected === role.id"
                    class="size-2 rounded-full bg-primary-text"
                />
            </span>
            <span class="flex min-w-0 flex-col">
                <span
                    class="flex flex-wrap items-center gap-1.5 text-[13.5px] font-emphasis"
                    :class="available(role) ? '' : 'text-muted-foreground'"
                >
                    {{ role.name }}
                    <RoleBadges :role="role" custom-only />
                </span>
                <RoleLine
                    class="text-[12.5px] text-muted-foreground"
                    :description="role.description"
                    :permissions="role.permissions"
                    :data-testid="`role-choice-line-${role.key ?? role.id}`"
                />
                <span
                    v-if="!available(role)"
                    :id="`role-choice-above-${role.id}`"
                    class="mt-0.5 inline-flex items-center gap-1 text-xs text-muted-foreground"
                    :data-testid="`role-choice-above-${role.key ?? role.id}`"
                >
                    <IconLock class="size-3 shrink-0" aria-hidden="true" />
                    {{ $t('socialhq_roles.members.menu.above') }}
                </span>
            </span>
        </button>
    </div>
</template>
