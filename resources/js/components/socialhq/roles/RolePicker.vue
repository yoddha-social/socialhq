<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconCheck, IconChevronDown, IconLock } from '@tabler/icons-vue';

import RoleBadges from '@/components/socialhq/roles/RoleBadges.vue';
import RoleLine from '@/components/socialhq/roles/RoleLine.vue';
import type { CompanyRole } from '@/components/socialhq/roles/roles';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { compare as compareRoles } from '@/routes/socialhq/roles';

const props = defineProps<{
    memberId: string;
    memberName: string;
    current: string | null;
    label: string;
    roles: CompanyRole[];
}>();

const emit = defineEmits<{ pick: [role: CompanyRole] }>();

// A role above the viewer's access stays in the list, with the reason written under it (roles audit UX-12).
const pick = (role: CompanyRole, event: Event): void => {
    if (!role.assignable) {
        event.preventDefault();

        return;
    }

    if (role.id !== props.current) {
        emit('pick', role);
    }
};
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <!-- Social HQ (roles audit R-21, UX-14): one width for every role, the full name on hover. -->
            <Button
                variant="outline"
                class="h-9 w-full min-w-0 justify-between gap-2 px-3 text-[13px] font-medium sm:w-[184px]"
                :title="label"
                :aria-label="
                    $t('socialhq_roles.members.menu.label', {
                        name: memberName,
                    })
                "
                :data-testid="`member-role-${memberId}`"
            >
                <span class="truncate">{{ label }}</span>
                <IconChevronDown class="size-3.5 text-muted-foreground" />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent
            align="end"
            class="w-[320px] p-1.5"
            :data-testid="`member-role-menu-${memberId}`"
        >
            <DropdownMenuItem
                v-for="role in roles"
                :key="role.id"
                class="items-start gap-2.5 px-2.5 py-2"
                :class="{ 'cursor-not-allowed': !role.assignable }"
                :aria-disabled="!role.assignable"
                :data-testid="`member-role-option-${role.key ?? role.id}`"
                @select="pick(role, $event)"
            >
                <IconCheck
                    class="mt-0.5 size-4 shrink-0"
                    :class="
                        role.id === current
                            ? 'text-primary-text'
                            : 'text-transparent'
                    "
                />
                <span class="flex min-w-0 flex-1 flex-col">
                    <span
                        class="flex flex-wrap items-center gap-1.5 text-[13.5px] font-emphasis"
                        :class="role.assignable ? '' : 'text-muted-foreground'"
                    >
                        {{ role.name }}
                        <RoleBadges :role="role" custom-only />
                    </span>
                    <RoleLine
                        class="text-[12.5px] leading-snug text-muted-foreground"
                        :description="role.description"
                        :permissions="role.permissions"
                    />
                    <span
                        v-if="!role.assignable"
                        class="mt-0.5 inline-flex items-center gap-1 text-xs text-muted-foreground"
                        :data-testid="`member-role-above-${role.key ?? role.id}`"
                    >
                        <IconLock class="size-3 shrink-0" aria-hidden="true" />
                        {{ $t('socialhq_roles.members.menu.above') }}
                    </span>
                </span>
            </DropdownMenuItem>
            <DropdownMenuSeparator />
            <div class="px-2.5 pt-1 pb-1">
                <Link
                    :href="compareRoles()"
                    class="text-[12.5px] font-medium text-primary-text hover:underline"
                    data-testid="member-role-compare"
                >
                    {{ $t('socialhq_roles.members.menu.compare') }} →
                </Link>
            </div>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
