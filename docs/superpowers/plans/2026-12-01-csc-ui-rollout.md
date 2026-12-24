# CARES csc-ui Rollout Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Bring CARES (`psed-app`) onto the shared `@cscro8/ui` design
system — tokens, dark mode, the `AppShell` layout, and shared primitive
components — the same way ROOMS and ICT SRTS already did.

**Architecture:** `@cscro8/ui` is consumed as `file:../csc-ui`. Phase 1
(infrastructure) swaps the hand-copied token block for `@cscro8/ui/tokens.css`,
wires up `theme.js` for dark mode, and rewrites `StaffLayout.vue` to wrap
`AppShell`. This app's `StaffLayout.vue` already builds its nav from
server-provided, pre-filtered `page.props.navigation` (like ROOMS), and
already uses `ModuleSearch`/`OfficeSwitcher`/`AboutDialog`/
`SessionTimeoutDialog`/`AppFooter` — the closest of the five target apps to
ROOMS's already-migrated shape. Phase 2 (component sweep) replaces every
local duplicate of a `csc-ui` primitive at its call sites, then deletes it.

**Tech Stack:** Laravel (PHP 8.4), Inertia v3 + Vue 3 (JavaScript only),
Tailwind v4, Vite, PHPUnit.

**Spec:** `../imis_v2/docs/superpowers/specs/2026-12-01-csc-ui-module-rollout-design.md`
(sibling repo `imis_v2`). Read it first; this plan argues from it.

## Global Constraints

- No backend/controller changes, no new permissions, no new features.
- `resources/css/app.css`'s `@theme` block (lines 14–166) has **no**
  genuinely custom token to preserve: `--color-csc-sky` and
  `--color-section-alt` are declared but confirmed unused anywhere else in
  `resources/`, and `--animate-shimmer` (with its `@keyframes shimmer`) is
  likewise declared and never referenced — all three drop cleanly. The
  rest matches `csc-ui/css/tokens.css` (the `--animate-indeterminate`
  keyframe shape changes slightly as a result — an intentional parity
  improvement, not a regression to chase).
- No dark mode exists today. Per the project owner, the toggle is exposed
  in the user menu immediately.
- This app has no separate public/unauthenticated layout — only
  `StaffLayout.vue` — so there is no "don't wrap in AppShell" case to
  handle here.
- `navItems` already arrive pre-filtered from the server
  (`page.props.navigation`, built by `App\Support\Modules`) — unlike
  JPortal/GAD Corner/ETTS, no client-side `isPermitted` needs wiring.
- Commit after each task; push to `main` only in the final task.

## Review Focus

- **The `OfficeSwitcher` disappearing from the header** — it's not present
  in ROOMS's already-migrated `AppShell` usage (which this plan otherwise
  mirrors closely), so it's easy to forget when copying that pattern.
  Task 4 explicitly keeps it in the `#actions` slot.
- **Dark mode flashing light on reload** if the boot script in
  `app.blade.php` loads after the stylesheet paints.
- **`useDialog()` callers breaking silently.** Six files import the local
  `Composables/useDialog.js`; Task 5 retargets all six before deleting it.
- **The sidebar's docked/open preference resetting** if `AppShell`'s
  `storageKey` doesn't match the existing `cares.sidebar-open` key.
- **`Appointments/AppointmentDetailsModal.vue` and `Appointments/ImportModal.vue`**
  (domain-specific, not in the duplicate list) silently breaking if they
  internally import one of the deleted primitives — Task 5's grep-based
  retargeting covers these as ordinary callers, not just the files listed
  under "Components/UI" etc.

---

### Task 1: Dependency and Vite wiring

**Files:**
- Modify: `package.json`
- Modify: `vite.config.js`

- [ ] **Step 1: Add the dependency** — `"@cscro8/ui": "file:../csc-ui"` to `dependencies`.
- [ ] **Step 2: Install** — `npm install`.
- [ ] **Step 3: Update `vite.config.js`** — add `resolve: { dedupe: ['vue', '@inertiajs/vue3'] }` and extend `server` with `fs: { allow: ['.', '../csc-ui'] }`.
- [ ] **Step 4: Build** — `npm run build`, expected: succeeds.
- [ ] **Step 5: Commit**

```bash
git add package.json package-lock.json vite.config.js
git commit -m "build: depend on @cscro8/ui"
```

---

### Task 2: Swap the token block for `@cscro8/ui/tokens.css`

**Files:**
- Modify: `resources/css/app.css:14-166`

- [ ] **Step 1: Replace the `@theme` block**

Delete lines 14–166 in full (confirmed no genuinely custom token survives —
`--color-csc-sky`, `--color-section-alt`, and `--animate-shimmer`/its
`@keyframes shimmer` are all unused). Replace with:
```css
@import '@cscro8/ui/tokens.css';
```

- [ ] **Step 2: Build** — `npm run build`, expected: succeeds.

- [ ] **Step 3: Visual check** — dev server: sign-in page, dashboard.
  Expected: unchanged (the shared tokens are a superset).

- [ ] **Step 4: Commit**

```bash
git add resources/css/app.css
git commit -m "feat: adopt @cscro8/ui's shared design tokens"
```

---

### Task 3: Dark mode (`theme.js`) wired and exposed

**Files:**
- Create: `resources/js/Composables/useTheme.js`
- Modify: `resources/views/app.blade.php`
- Modify: `resources/js/Components/Navigation/UserMenu.vue`

- [ ] **Step 1: Create `useTheme.js`**

```js
import { createTheme } from '@cscro8/ui/theme';

export const useTheme = createTheme('cares-theme');
```

- [ ] **Step 2: Add the before-first-paint boot script**

In `resources/views/app.blade.php`, immediately after the `viewport` meta
tag in `<head>` (no CSP nonce on this script — this app's `<head>` has none
today; its one existing nonce is on a `<body>` script and stays untouched):
```blade
{{-- Apply the remembered appearance before first paint (see useTheme.js). --}}
<script>
    (function () {
        try {
            var t = localStorage.getItem('cares-theme');
            var dark = t === 'dark' || (t === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.setAttribute('data-theme', dark ? 'dark' : 'light');
        } catch (e) {}
    })();
</script>
```

- [ ] **Step 3: Add the toggle to `UserMenu.vue`**

Mirror IMIS's `UserMenu.vue` (`imis_v2/resources/js/Components/Navigation/UserMenu.vue:24-28,128-144`):
import `useTheme`, add `const { theme, setTheme } = useTheme();` and the
`themeOptions` array; insert the "Appearance" group (this app's `groupClass`
already matches IMIS's) with the 3-button row calling `setTheme(option.value)`.

- [ ] **Step 4: Build and manually verify**

Run: `npm run build`; toggle Light/Dark/Auto in the user menu, confirm
`data-theme` flips and persists on reload.

- [ ] **Step 5: Commit**

```bash
git add resources/js/Composables/useTheme.js resources/views/app.blade.php resources/js/Components/Navigation/UserMenu.vue
git commit -m "feat: add dark mode via @cscro8/ui's theme.js"
```

---

### Task 4: `StaffLayout.vue` becomes a thin `AppShell` wrapper

**Files:**
- Modify: `resources/js/Layouts/StaffLayout.vue` (full rewrite of its current 209 lines)

**Interfaces:**
- Consumes: `AppShell` from `@cscro8/ui/Layouts/AppShell.vue`.

- [ ] **Step 1: Rewrite `StaffLayout.vue`**

Delete entirely: `STORAGE_KEY`/`DESKTOP_QUERY` constants, `sidebarOpen`/
`isDesktop`/`menuButtonRef`/`sidebarRef` refs, `readPreference`/
`savePreference`/`setSidebar`/`onKeydown`/`isTypingTarget`/`onGlobalKeydown`/
`onMediaChange`, the `mediaQuery`/`removeNavigateListener` lifecycle hooks,
and the local `Icon`/`SidebarNav` imports — `AppShell` owns all of this.

Keep: `navItems = computed(() => usePage().props.navigation)`, `useBranding()`,
`aboutOpen` ref, and the `UserMenu`/`OfficeSwitcher`/`ModuleSearch`/
`AboutDialog`/`SessionTimeoutDialog`/`AppFooter` imports.

New template, following ROOMS's `StaffLayout.vue` pattern exactly (same
shape ROOMS already uses, with `OfficeSwitcher` added to `#actions`):
```vue
<AppShell
    :nav-items="navItems"
    variant="admin"
    storage-key="cares.sidebar-open"
    default-open
    search-selector="[data-module-search]"
>
    <template #brand>
        <img :src="brand.logo" alt="CSC" class="h-9 w-auto" />
        <span class="hidden flex-col sm:flex">
            <span class="text-lg leading-tight font-semibold text-link">CSC RO VIII</span>
            <span class="text-2xs leading-tight text-text-muted">Centralized Appointment Attestation and Reporting via Electronic System</span>
        </span>
    </template>

    <template #search><ModuleSearch id="header-search" /></template>
    <template #search-mobile><ModuleSearch id="header-search-mobile" /></template>

    <template #actions>
        <OfficeSwitcher />
        <UserMenu v-if="page.props.auth.user" :user="page.props.auth.user" @about="aboutOpen = true" />
    </template>

    <template #overlays>
        <AboutDialog :open="aboutOpen" @close="aboutOpen = false" />
        <SessionTimeoutDialog v-if="page.props.auth.user" />
    </template>

    <template #sidebar-footer>
        <div class="px-3 text-xs leading-relaxed text-white/70">
            <p class="font-medium text-white/90">CARES v{{ page.props.app?.version }}</p>
            <p>CSC Regional Office VIII</p>
        </div>
    </template>

    <template #footer><AppFooter class="print:hidden" @about="aboutOpen = true" /></template>

    <slot />
</AppShell>
```

- [ ] **Step 2: Build** — `npm run build`, expected: succeeds.

- [ ] **Step 3: Manual click-through**

Dev server: confirm the sidebar renders the same nav as before, toggle
closed/open and reload (persists via `cares.sidebar-open`), shrink below
1024px (overlays), "/" and Ctrl/Cmd+K focus the header search, the office
switcher still works.

- [ ] **Step 4: Commit**

```bash
git add resources/js/Layouts/StaffLayout.vue
git commit -m "feat: rebuild StaffLayout on @cscro8/ui's AppShell"
```

---

### Task 5: Component sweep — delete local duplicates

**Files:**
- Modify: every file under `resources/js/` importing one of the files listed below (including `Appointments/AppointmentDetailsModal.vue` and `Appointments/ImportModal.vue` if they do)
- Delete: the 27 duplicate files listed below
- Modify: `resources/js/app.js` (swap the `DialogHost` import)

Duplicate files to delete after retargeting every importer:

- `UI/`: `Badge.vue`, `Button.vue`, `Card.vue`, `EmptyState.vue`, `Icon.vue`, `OrbitCircles.vue`, `PageHeader.vue`, `Pagination.vue`, `ProgressBar.vue`, `Spinner.vue`, `Table.vue`, `tones.js`, `UserAvatar.vue` (13)
- `Forms/`: `Checkbox.vue`, `FileInput.vue`, `FormGroup.vue`, `HelperText.vue`, `InputError.vue`, `InputLabel.vue`, `Radio.vue`, `Textarea.vue`, `TextInput.vue` (9)
- `Feedback/`: `Alert.vue`, `DialogHost.vue`, `Modal.vue` (3)
- `Navigation/`: `Breadcrumbs.vue`, `SidebarNav.vue` (2)
- `Composables/useDialog.js` (6 known callers — reconfirm with grep)

Not duplicates — keep untouched: `UI/ErrorPage.vue`, `Forms/Combobox.vue`,
`Forms/PeriodPicker.vue`, `Forms/SearchBox.vue`,
`Feedback/SessionTimeoutDialog.vue`, `Feedback/TransitionSplash.vue`,
`Navigation/AboutDialog.vue`, `Navigation/AppFooter.vue`,
`Navigation/ModuleSearch.vue`, `Navigation/OfficeSwitcher.vue`,
`Navigation/UserMenu.vue`, `Admin/DashboardBanner.vue`, `Admin/MetricCard.vue`,
`Appointments/*`.

- [ ] **Step 1: Retarget imports, file by file**

For each file in the duplicate list: `grep -rl "Components/<Group>/<Name>" resources/js`
(or `Composables/useDialog`), change each import to
`@cscro8/ui/Components/<Group>/<Name>.vue` (or `@cscro8/ui/Composables/useDialog.js`).
If a call site needs a prop/slot the `csc-ui` version doesn't have, stop and
report it rather than forcing a mismatch.

- [ ] **Step 2: Update `app.js`**

Change `import DialogHost from './Components/Feedback/DialogHost.vue';` to
`import DialogHost from '@cscro8/ui/Components/Feedback/DialogHost.vue';`.

- [ ] **Step 3: Delete the 27 duplicate files plus `useDialog.js`**

```bash
git rm resources/js/Components/UI/{Badge,Button,Card,EmptyState,Icon,OrbitCircles,PageHeader,Pagination,ProgressBar,Spinner,Table,UserAvatar}.vue resources/js/Components/UI/tones.js
git rm resources/js/Components/Forms/{Checkbox,FileInput,FormGroup,HelperText,InputError,InputLabel,Radio,Textarea,TextInput}.vue
git rm resources/js/Components/Feedback/{Alert,DialogHost,Modal}.vue
git rm resources/js/Components/Navigation/{Breadcrumbs,SidebarNav}.vue
git rm resources/js/Composables/useDialog.js
```

- [ ] **Step 4: Build** — `npm run build`, fix any dangling import until it succeeds.

- [ ] **Step 5: Run the test suite** — `composer test` (runs `artisan config:clear` then `artisan test`), expected: passes.

- [ ] **Step 6: Manual click-through**

Dev server: a list page, a form, a modal, an appointment-import modal, a
toast/confirm — in both light and dark.

- [ ] **Step 7: Commit**

```bash
git add -A
git commit -m "refactor: replace local UI primitives with @cscro8/ui"
```

---

### Task 6: Final verification and ship

**Files:** none (verification only)

- [ ] **Step 1: Full build** — `npm run build`, expected: succeeds.
- [ ] **Step 2: Full test suite** — `composer test`, expected: all pass.
- [ ] **Step 3: Full manual click-through** — sign-in, dashboard, one list
  page, one form, one modal, the dark-mode toggle.
- [ ] **Step 4: Push**

```bash
git push origin main
```
