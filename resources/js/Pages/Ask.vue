<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';

const question = ref('');
const answer = ref('');
const sources = ref([]);
const loading = ref(false);

async function ask() {
    loading.value = true;
    try {
        const { data } = await window.axios.post(route('ask.store'), { question: question.value });
        answer.value = data.answer;
        sources.value = data.sources;
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <Head title="Ask your documents" />
    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">Ask your documents</h2>
        </template>

        <div class="py-12">
            <div class="max-w-3xl mx-auto sm:px-6 lg:px-8 space-y-6">
                <form @submit.prevent="ask" class="bg-white p-6 shadow sm:rounded-lg space-y-4">
                    <input v-model="question" type="text" placeholder="e.g. Which invoices include ibuprofen?"
                        class="block w-full rounded-md border-gray-300" />
                    <button :disabled="loading || !question"
                        class="bg-indigo-600 text-white px-4 py-2 rounded-md disabled:opacity-50">
                        {{ loading ? 'Thinking...' : 'Ask' }}
                    </button>
                </form>

                <div v-if="answer" class="bg-white p-6 shadow sm:rounded-lg space-y-4">
                    <p class="whitespace-pre-wrap">{{ answer }}</p>
                    <div class="border-t pt-3 text-sm text-gray-500 space-y-1">
                        <p class="font-medium">Sources retrieved</p>
                        <p v-for="s in sources" :key="s.excerpt">
                            <Link :href="route('documents.show', s.document_id)" class="text-indigo-600">
                                doc {{ s.document_id }}
                            </Link>
                            (similarity {{ s.score }}): {{ s.excerpt }}
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template> 