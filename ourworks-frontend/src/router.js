import { createRouter, createWebHistory } from 'vue-router'
import { auth, canModerate, isAdmin, loadUser } from './auth'

import LoginView from './views/LoginView.vue'
import RegisterView from './views/RegisterView.vue'
import ForgotPasswordView from './views/ForgotPasswordView.vue'
import ResetPasswordView from './views/ResetPasswordView.vue'
import VerifyEmailView from './views/VerifyEmailView.vue'
import AccountView from './views/AccountView.vue'
import ConfirmEmailChangeView from './views/ConfirmEmailChangeView.vue'
import BrowseView from './views/BrowseView.vue'
import ContentRulesView from './views/ContentRulesView.vue'
import LegalPageView from './views/LegalPageView.vue'
import WorkView from './views/WorkView.vue'
import ChapterView from './views/ChapterView.vue'
import MyWorksView from './views/MyWorksView.vue'
import NewWorkView from './views/NewWorkView.vue'
import EditWorkView from './views/EditWorkView.vue'
import ChapterEditorView from './views/ChapterEditorView.vue'
import ModerationLayout from './views/moderation/ModerationLayout.vue'
import ReportsView from './views/moderation/ReportsView.vue'
import PseudonymsView from './views/moderation/PseudonymsView.vue'
import TagsView from './views/moderation/TagsView.vue'
import LogView from './views/moderation/LogView.vue'
import AccountsView from './views/moderation/AccountsView.vue'
import EvidenceView from './views/moderation/EvidenceView.vue'
import ModerationAppealsView from './views/moderation/AppealsView.vue'
import AppealsView from './views/AppealsView.vue'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    // The home page; the server renders it for search engines (HomePageController).
    { path: '/', component: BrowseView, meta: { wide: true } },
    { path: '/login', component: LoginView, meta: { guest: true, narrow: true } },
    { path: '/register', component: RegisterView, meta: { guest: true, narrow: true } },
    { path: '/forgot-password', component: ForgotPasswordView, meta: { guest: true, narrow: true } },
    // Paths below match the links the backend puts in emails.
    { path: '/reset-password', component: ResetPasswordView, meta: { narrow: true } },
    { path: '/verify-email', component: VerifyEmailView, meta: { auth: true, narrow: true } },
    { path: '/account', component: AccountView, meta: { auth: true, narrow: true } },
    { path: '/confirm-email', component: ConfirmEmailChangeView, meta: { auth: true, narrow: true } },

    { path: '/rules', component: ContentRulesView, meta: { title: 'Content rules' } },
    { path: '/terms', component: LegalPageView, props: { page: 'terms' } },
    { path: '/privacy', component: LegalPageView, props: { page: 'privacy' } },
    { path: '/legal-notice', component: LegalPageView, props: { page: 'legal-notice' } },
    { path: '/works', component: BrowseView, meta: { title: 'Browse works', wide: true } },
    // A tag's own address, for search engines and sharing; the server renders it too (TagPageController).
    { path: '/tags/:id(\\d+)', component: BrowseView, meta: { wide: true } },
    { path: '/works/new', component: NewWorkView, meta: { auth: true, title: 'New work' } },
    { path: '/works/:id', component: WorkView },
    { path: '/works/:id/edit', component: EditWorkView, meta: { auth: true, title: 'Edit work' } },
    { path: '/works/:workId/chapters/new', component: ChapterEditorView, meta: { auth: true, title: 'New chapter' } },
    { path: '/works/:workId/chapters/:chapterId/edit', component: ChapterEditorView, meta: { auth: true, title: 'Edit chapter' } },
    { path: '/works/:workId/chapters/:chapterId', component: ChapterView, meta: { reader: true } },
    { path: '/my-works', component: MyWorksView, meta: { auth: true, title: 'My works' } },
    { path: '/appeals', component: AppealsView, meta: { auth: true, narrow: true, title: 'Appeals' } },
    {
      path: '/moderation',
      component: ModerationLayout,
      meta: { auth: true, moderator: true, title: 'Moderation' },
      redirect: '/moderation/reports',
      children: [
        { path: 'reports', component: ReportsView },
        { path: 'appeals', component: ModerationAppealsView },
        { path: 'pseudonyms', component: PseudonymsView },
        { path: 'tags', component: TagsView },
        { path: 'log', component: LogView },
        { path: 'accounts', component: AccountsView, meta: { admin: true } },
        { path: 'evidence', component: EvidenceView, meta: { admin: true } },
      ],
    },
  ],
  scrollBehavior: (to, from, savedPosition) => savedPosition ?? (to.path === from.path ? undefined : { top: 0 }),
})

router.beforeEach(async (to) => {
  if (!auth.loaded) await loadUser()

  if (to.meta.auth && !auth.user) return { path: '/login', query: { redirect: to.fullPath } }
  if (to.meta.guest && auth.user) return '/works'
  // The API enforces these too; this just keeps people off pages that would only show errors.
  if ((to.meta.moderator && !canModerate()) || (to.meta.admin && !isAdmin())) return '/works'
})

// Pages that know a better title (a work, a chapter) set it once loaded.
router.afterEach((to) => {
  document.title = to.meta.title ? `${to.meta.title} — OurWorks` : 'OurWorks — Fanfiction Archive'
})

export default router
