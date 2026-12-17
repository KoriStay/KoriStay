<script setup lang="ts">
import { useAuthFlow } from '~/features/auth/composables/useAuthFlow'
import { useWorkspaceStore } from '~/features/workspace/stores/workspace.store'
import AuthForm from '~/features/auth/components/AuthForm.vue'
import AccountPending from '~/features/auth/components/AccountPending.vue'
import InvitationDialog from '~/features/auth/components/InvitationDialog.vue'
import { lazyModule } from '~/shared/utils/lazyModule'
const WorkspaceView = lazyModule(() => import('~/features/workspace/components/WorkspaceView.vue'))
const flow = useAuthFlow()
const workspaceStore = useWorkspaceStore()
const { account, loading, workspace, inviteDialog, invitation, warning, busy, send, expired } = flow
definePageMeta({ alias: ['/invitations/accept', '/admin'] })
</script>

<template>
  <main v-if="loading" class="grid min-h-dvh place-items-center bg-default text-muted">
    <p role="status">Memulihkan sesi…</p>
  </main>
  <AuthForm v-else-if="!account" :flow="flow" />

  <div v-else-if="account">
    <WorkspaceView
      v-if="account.user.email_verified && (account.user.is_super_admin || account.workspaces.length)"
      :key="workspaceStore.revision"
      :workspace="workspace"
      :spaces="account.workspaces"
      :admin="account.user.is_super_admin"
      :username="account.user.name"
      :user-id="account.user.id"
      @switch="workspaceStore.select($event)"
      @logout="send('logout', {})"
      @invite="inviteDialog?.showModal()"
      @expired="expired"
    />
    <AccountPending v-else :flow="flow" />
    <InvitationDialog
      v-if="account.user.email_verified"
      ref="inviteDialog"
      v-model="invitation"
      :busy="busy"
      :warning="warning"
      @accept="send('invitations/accept', { token: invitation })"
      @closed="warning = ''"
    />
  </div>
</template>
