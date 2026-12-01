<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { IconCheck } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';

import InputError from '@/components/InputError.vue';
import RoleChoiceList from '@/components/socialhq/roles/RoleChoiceList.vue';
import type { CompanyRole } from '@/components/socialhq/roles/roles';
import { Avatar } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { filterBySearch } from '@/lib/search';
import { store as addMember } from '@/routes/socialhq/members';
import type { Teammate } from '@/types/members';

// Social HQ (roles audit R-7): someone already on the team joins this
// workspace at once, with a role the person adding may give. No invite.
const props = defineProps<{
    teammates: Teammate[];
    roles: CompanyRole[];
    workspaceName: string;
}>();

const open = defineModel<boolean>('open', { default: false });

/** Past this many people, a search box narrows the list. */
const SEARCH_FROM = 6;

const userId = ref<string | null>(null);
const roleId = ref<string | null>(null);
const search = ref('');
const errors = ref<Record<string, string>>({});
const processing = ref(false);

const isAvailable = (role: CompanyRole): boolean => role.assignable === true;

const shown = computed(() =>
    filterBySearch(props.teammates, search.value, (person) => [
        person.name,
        person.email,
    ]),
);

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    errors.value = {};
    search.value = '';
    userId.value = props.teammates.length === 1 ? props.teammates[0].id : null;
    roleId.value =
        (
            props.roles.find(
                (role) => role.key === 'editor' && isAvailable(role),
            ) ?? props.roles.find(isAvailable)
        )?.id ?? null;
});

const pick = (person: Teammate): void => {
    userId.value = person.id;
};

const closeDialog = (): void => {
    open.value = false;
};

const submit = (): void => {
    processing.value = true;
    errors.value = {};

    router.post(
        addMember.url(),
        { user_id: userId.value, role_id: roleId.value },
        {
            preserveScroll: true,
            onSuccess: closeDialog,
            onError: (failed) => {
                errors.value = failed;
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent class="sm:max-w-lg" data-testid="add-team-member-dialog">
            <DialogHeader>
                <DialogTitle data-testid="add-team-member-title">{{
                    $t('socialhq_members.add.title', {
                        workspace: workspaceName,
                    })
                }}</DialogTitle>
                <DialogDescription>
                    {{
                        $t('socialhq_members.add.description', {
                            workspace: workspaceName,
                        })
                    }}
                </DialogDescription>
            </DialogHeader>

            <form class="flex flex-col gap-4" @submit.prevent="submit">
                <div class="grid gap-2">
                    <Label id="add-team-member-person-label">{{
                        $t('socialhq_members.add.person')
                    }}</Label>
                    <Input
                        v-if="teammates.length > SEARCH_FROM"
                        v-model="search"
                        type="search"
                        aria-labelledby="add-team-member-person-label"
                        data-testid="add-team-member-search"
                    />
                    <div
                        role="radiogroup"
                        aria-labelledby="add-team-member-person-label"
                        class="flex max-h-56 flex-col gap-1.5 overflow-y-auto"
                    >
                        <button
                            v-for="person in shown"
                            :key="person.id"
                            type="button"
                            role="radio"
                            :aria-checked="userId === person.id"
                            class="flex items-center gap-3 rounded-lg border px-3 py-2 text-left transition-colors hover:bg-accent"
                            :class="
                                userId === person.id
                                    ? 'border-primary-text bg-primary-subtle/40'
                                    : 'border-border'
                            "
                            :data-testid="`add-team-member-person-${person.id}`"
                            @click="pick(person)"
                        >
                            <Avatar
                                :src="person.photo_url"
                                :name="person.name"
                                class="size-8 shrink-0 rounded-md"
                                fallback-class="bg-sidebar-accent text-xs text-sidebar-accent-foreground"
                            />
                            <span class="flex min-w-0 flex-1 flex-col">
                                <span
                                    class="truncate text-[13.5px] font-emphasis"
                                    >{{ person.name }}</span
                                >
                                <span
                                    class="truncate text-[12.5px] text-muted-foreground"
                                    >{{ person.email }}</span
                                >
                            </span>
                            <IconCheck
                                v-if="userId === person.id"
                                class="size-4 shrink-0 text-primary-text"
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                    <InputError :message="errors.user_id" />
                </div>

                <div class="grid gap-2">
                    <Label id="add-team-member-role-label">{{
                        $t('socialhq_members.add.role', {
                            workspace: workspaceName,
                        })
                    }}</Label>
                    <RoleChoiceList
                        v-model="roleId"
                        :roles="roles"
                        :available="isAvailable"
                        labelled-by="add-team-member-role-label"
                    />
                    <InputError :message="errors.role_id" />
                </div>

                <DialogFooter>
                    <Button
                        variant="ghost"
                        type="button"
                        data-testid="add-team-member-cancel"
                        @click="closeDialog"
                    >
                        {{ $t('settings.members.cancel') }}
                    </Button>
                    <Button
                        type="submit"
                        :loading="processing"
                        :disabled="!userId || !roleId"
                        data-testid="add-team-member-submit"
                    >
                        {{ $t('socialhq_members.add.submit') }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
