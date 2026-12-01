<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import { asSentence, roleLineKeys } from '@/components/socialhq/roles/roles';
import type { WorkspacePermission } from '@/types';

/**
 * What a role does in one line: its own sentence while that is true, else
 * one written from its switches (roles audit UX-2: a built-in role the owner
 * changed, or a custom role without a description). Every picker, the roles
 * pages and the person's own role read it from here.
 */
const props = defineProps<{
    description?: string | null;
    permissions: WorkspacePermission[];
}>();

const page = usePage();
const locale = computed(
    () => (page.props.locale as string | undefined) ?? 'en',
);
const phrases = computed(() => roleLineKeys(props.permissions));
</script>

<template>
    <span data-testid="role-line">
        <template v-if="description">{{ description }}</template>
        <template v-else-if="phrases.length">{{
            asSentence(
                phrases.map((key) => $t(key)),
                locale,
            )
        }}</template>
        <template v-else>{{ $t('socialhq_roles.line.nothing') }}</template>
    </span>
</template>
