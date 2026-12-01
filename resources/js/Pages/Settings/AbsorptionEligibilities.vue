<script setup>
import { computed, ref, watch } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import StaffLayout from '@/Layouts/StaffLayout.vue';
import PageHeader from '@/Components/UI/PageHeader.vue';
import Button from '@/Components/UI/Button.vue';
import Card from '@/Components/UI/Card.vue';
import Icon from '@/Components/UI/Icon.vue';
import Alert from '@/Components/Feedback/Alert.vue';
import InputError from '@/Components/Forms/InputError.vue';

/**
 * Which eligibilities count toward absorption. A first-time entrant is counted as absorbed (Absorption Report,
 * IPMR 5.1/5.2, the dashboard) only when the eligibility used is ticked here: the CSC-issued ones.
 */
const props = defineProps({
    eligibilities: { type: Array, required: true },
    lastSet: { type: Object, default: null },
});

const form = useForm({ eligibilities: [] });
const load = () => {
    form.eligibilities = props.eligibilities.filter((e) => e.counts).map((e) => e.name);
    form.clearErrors();
};
watch(() => props.eligibilities, load, { immediate: true });

const search = ref('');
const shown = computed(() => {
    const q = search.value.trim().toLowerCase();

    return q ? props.eligibilities.filter((e) => e.name.toLowerCase().includes(q)) : props.eligibilities;
});

const dirty = computed(() => {
    const saved = props.eligibilities.filter((e) => e.counts).map((e) => e.name).sort();
    const now = [...form.eligibilities].sort();

    return saved.length !== now.length || saved.some((n, i) => n !== now[i]);
});

const setShown = (on) => {
    const names = new Set(shown.value.map((e) => e.name));
    form.eligibilities = on
        ? [...new Set([...form.eligibilities, ...names])]
        : form.eligibilities.filter((n) => !names.has(n));
};

const save = () => form.put('/settings/absorption-eligibilities', { preserveScroll: true });
const formatDate = (iso) => new Date(iso).toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
</script>

<template>
    <Head title="Absorption Eligibilities" />

    <StaffLayout>
        <PageHeader
            title="Absorption Eligibilities"
            description="The CSC-issued eligibilities. A first-time entrant is counted as absorbed only when the eligibility used is ticked here."
            :breadcrumbs="[{ label: 'Settings' }, { label: 'Absorption Eligibilities' }]"
        />

        <Alert tone="info" class="mb-4">
            An appointment is counted as absorbed when it is marked <strong>First-time entrant</strong>, was approved or validated in the period, and
            used one of the eligibilities ticked below. This decides who is listed in the Absorption Report, IPMR items 5.1 and 5.2, and the dashboard's
            Absorbed figure. Leave non-CSC eligibilities (PRC board licences under RA 1080, driver's licences and the like) unticked.
        </Alert>

        <form @submit.prevent="save">
            <Card
                title="Eligibilities"
                icon="checkCircle"
                :description="`${form.eligibilities.length} of ${eligibilities.length} count toward absorption.`"
            >
                <div class="mb-4 flex flex-wrap items-center gap-2">
                    <label for="elig-search" class="sr-only">Find an eligibility</label>
                    <input
                        id="elig-search"
                        v-model="search"
                        type="search"
                        placeholder="Find an eligibility"
                        class="w-64 rounded-md border border-border bg-surface px-3 py-1.5 text-sm focus:outline-none focus-visible:ring-2 focus-visible:ring-focus-ring"
                    />
                    <Button type="button" variant="secondary" size="sm" @click="setShown(true)">Tick {{ search ? 'shown' : 'all' }}</Button>
                    <Button type="button" variant="secondary" size="sm" @click="setShown(false)">Untick {{ search ? 'shown' : 'all' }}</Button>
                </div>

                <fieldset>
                    <legend class="sr-only">Eligibilities that count toward absorption</legend>
                    <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                        <label
                            v-for="e in shown"
                            :key="e.name"
                            class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-focus-ring"
                            :class="form.eligibilities.includes(e.name) ? 'border-primary bg-info-bg' : 'border-border hover:border-primary/40'"
                        >
                            <input v-model="form.eligibilities" type="checkbox" :value="e.name" class="mt-0.5 size-4 accent-primary focus:outline-none" />
                            <span class="min-w-0">
                                <span class="block text-sm font-medium text-text">{{ e.name }}</span>
                                <span class="block text-xs text-text-muted">
                                    {{ e.appointments ? `${e.appointments} appointment${e.appointments === 1 ? '' : 's'}` : 'Not used yet' }}
                                </span>
                            </span>
                        </label>
                    </div>
                    <p v-if="!shown.length" class="text-sm text-text-muted">No eligibility matches "{{ search }}".</p>
                </fieldset>
                <InputError :message="form.errors.eligibilities" class="mt-2" />
            </Card>

            <div class="mt-4 flex flex-wrap items-center justify-end gap-3">
                <span v-if="lastSet" class="text-xs text-text-muted">Last changed {{ formatDate(lastSet.at) }}<span v-if="lastSet.by"> · {{ lastSet.by }}</span></span>
                <Button type="submit" variant="success" :loading="form.processing" :disabled="!dirty"><Icon name="check" size="sm" />Save</Button>
            </div>
        </form>
    </StaffLayout>
</template>
