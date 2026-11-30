<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

const props = defineProps({
    document: Object,
    reviewReasons: { type: Array, default: () => [] },
});

const fields = props.document.latest_extraction?.extracted_fields ?? {};

const form = useForm({
    vendor_name: fields.vendor_name,
    invoice_number: fields.invoice_number,
    total_amount: fields.total_amount,
    due_date: fields.due_date,
});

const review = props.document.latest_extraction?.agent_review;
const suggestions = review?.suggested_changes ?? {};
const hasSuggestions = Object.keys(suggestions).length > 0;

// Only fills the form: nothing is saved until the user approves.
function useSuggestions() {
    Object.assign(form, suggestions);
}

function submit() {
    form.patch(route('documents.update', props.document.id));
}
</script>

<template>
    <Head :title="document.original_filename" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ document.original_filename }}
            </h2>
        </template>

        <div class="py-12">
            <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">

                <div class="bg-white p-6 shadow sm:rounded-lg">
                    <p class="text-sm text-gray-500">Status: <span class="font-medium">{{ document.status }}</span></p>
                    <p class="text-sm text-gray-500">Type: {{ document.document_type }}</p>
                    <p v-if="document.latest_extraction?.confidence_score" class="text-sm text-gray-500">
                        Confidence: {{ document.latest_extraction.confidence_score }}%
                    </p>
                    <p v-if="document.latest_extraction" class="text-sm text-gray-500">
                        {{ document.latest_extraction.input_tokens }} in /
                        {{ document.latest_extraction.output_tokens }} out tokens ·
                        {{ document.latest_extraction.latency_ms }} ms ·
                        ${{ Number(document.latest_extraction.cost_usd ?? 0).toFixed(6) }}
                    </p>
                </div>

                <div v-if="review" class="bg-white p-6 shadow sm:rounded-lg">
                    <h3 class="font-medium mb-1">Agent Review</h3>

                    <p v-if="review.status !== 'completed'" class="text-sm text-gray-500">
                        The agent could not reach a conclusion. Please review the fields yourself.
                    </p>

                    <template v-else>
                        <p class="text-sm font-medium text-gray-800">{{ review.verdict.replaceAll('_', ' ') }}</p>
                        <p class="text-sm text-gray-600 mt-1">{{ review.summary }}</p>

                        <div v-if="hasSuggestions" class="mt-3">
                            <p class="text-sm font-medium text-gray-700">Suggested changes</p>
                            <ul class="text-sm text-gray-600 list-disc ml-5">
                                <li v-for="(value, field) in suggestions" :key="field">{{ field }}: {{ value }}</li>
                            </ul>
                            <button v-if="document.status === 'needs_review'" type="button" @click="useSuggestions"
                                class="mt-2 text-sm underline text-indigo-700">
                                Copy into the form
                            </button>
                        </div>
                    </template>

                    <p v-if="review.steps?.length" class="text-xs text-gray-400 mt-3">
                        Tool calls: {{ review.steps.map((s) => s.tool).join(' → ') }} ·
                        {{ review.input_tokens }} in / {{ review.output_tokens }} out tokens ·
                        {{ review.latency_ms }} ms
                    </p>
                </div>

                <div v-if="document.status === 'needs_review'" class="bg-white p-6 shadow sm:rounded-lg">
                    <h3 class="font-medium mb-1">Review & Correct</h3>
                    <p class="text-sm text-amber-700 mb-4">
                        Check these fields against the invoice before approving.
                    </p>
                    <ul v-if="reviewReasons.length" class="text-sm text-amber-700 list-disc ml-5 mb-4">
                        <li v-for="reason in reviewReasons" :key="reason">{{ reason }}</li>
                    </ul>

                    <form @submit.prevent="submit" class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Vendor Name</label>
                            <input v-model="form.vendor_name" type="text" class="mt-1 block w-full rounded-md border-gray-300" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Invoice Number</label>
                            <input v-model="form.invoice_number" type="text" class="mt-1 block w-full rounded-md border-gray-300" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Total Amount</label>
                            <input v-model="form.total_amount" type="number" step="0.01" class="mt-1 block w-full rounded-md border-gray-300" />
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Due Date</label>
                            <input v-model="form.due_date" type="date" class="mt-1 block w-full rounded-md border-gray-300" />
                        </div>

                        <button type="submit" :disabled="form.processing"
                            class="bg-green-600 text-white px-4 py-2 rounded-md disabled:opacity-50">
                            {{ form.processing ? 'Saving...' : 'Approve & Save' }}
                        </button>
                    </form>
                </div>

                <div v-if="document.latest_extraction" class="bg-white p-6 shadow sm:rounded-lg">
                    <h3 class="font-medium mb-3">Extracted Data</h3>
                    <pre class="bg-gray-50 p-4 rounded text-sm overflow-x-auto">{{
                        JSON.stringify(document.latest_extraction.extracted_fields, null, 2)
                    }}</pre>
                </div>

                <div v-else class="bg-white p-6 shadow sm:rounded-lg text-gray-500">
                    Still processing — refresh in a moment.
                </div>

            </div>
        </div>
    </AuthenticatedLayout>
</template>