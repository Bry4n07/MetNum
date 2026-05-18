<script setup>
import axios from 'axios';
import { computed, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';

const methodOptions = [
    { value: 'bisection', label: 'Biseccion' },
    { value: 'false_position', label: 'Regla Falsa' },
    { value: 'newton', label: 'Newton' },
    { value: 'secant', label: 'Secante' },
];

const form = ref({
    method: 'bisection',
    function: '',
    a: '',
    b: '',
    xi: '',
    xi_1: '',
    f_prime: '',
    tolerance: 0.001,
    max_iterations: 100,
});

const loading = ref(false);
const errorMessage = ref('');
const result = ref(null);
const history = ref([]);
const historyStorageKey = 'metnum-history-v1';

const hasResult = computed(() => result.value !== null);
const resultSteps = computed(() => result.value?.steps ?? []);
const usesInterval = computed(() => ['bisection', 'false_position'].includes(form.value.method));
const usesNewton = computed(() => form.value.method === 'newton');
const usesSecant = computed(() => form.value.method === 'secant');
const tableColumns = computed(() => {
    const map = {
        bisection: [
            { key: 'iteration', label: 'i' },
            { key: 'a', label: 'a' },
            { key: 'b', label: 'b' },
            { key: 'xr', label: 'xr' },
            { key: 'f_a', label: 'f(a)' },
            { key: 'f_b', label: 'f(b)' },
            { key: 'f_xr', label: 'f(xr)' },
            { key: 't', label: 'T' },
        ],
        false_position: [
            { key: 'iteration', label: 'i' },
            { key: 'a', label: 'a' },
            { key: 'b', label: 'b' },
            { key: 'xr', label: 'xr' },
            { key: 'f_a', label: 'f(a)' },
            { key: 'f_b', label: 'f(b)' },
            { key: 'f_xr', label: 'f(xr)' },
            { key: 't', label: 'T' },
        ],
        newton: [
            { key: 'iteration', label: 'i' },
            { key: 'xi', label: 'xi' },
            { key: 'f_xi', label: 'f(xi)' },
            { key: 'f_prime_xi', label: "f'(xi)" },
            { key: 'xr', label: 'xr' },
            { key: 't', label: 'T' },
        ],
        secant: [
            { key: 'iteration', label: 'i' },
            { key: 'xi_1', label: 'xi_1' },
            { key: 'xi', label: 'xi' },
            { key: 'f_xi_1', label: 'f(xi_1)' },
            { key: 'f_xi', label: 'f(xi)' },
            { key: 'xr', label: 'xr' },
            { key: 't', label: 'T' },
        ],
    };

    return map[result.value?.method] ?? map.bisection;
});

onMounted(() => {
    try {
        const rawHistory = localStorage.getItem(historyStorageKey);

        if (rawHistory) {
            history.value = JSON.parse(rawHistory);
        }
    } catch {
        history.value = [];
    }
});

const persistHistory = () => {
    localStorage.setItem(historyStorageKey, JSON.stringify(history.value));
};

const addToHistory = (payload) => {
    history.value.unshift(payload);
    history.value = history.value.slice(0, 12);
    persistHistory();
};

const loadHistoryItem = (item) => {
    form.value = {
        method: item.method,
        function: item.function,
        a: item.a,
        b: item.b,
        xi: item.xi,
        xi_1: item.xi_1,
        f_prime: item.f_prime,
        tolerance: item.tolerance,
        max_iterations: item.max_iterations,
    };
};

const clearHistory = () => {
    history.value = [];
    localStorage.removeItem(historyStorageKey);
};

const calculate = async () => {
    loading.value = true;
    errorMessage.value = '';

    try {
        const response = await axios.post('/metnum/calculate', form.value);
        result.value = response.data;

        addToHistory({
            method: form.value.method,
            function: form.value.function,
            a: form.value.a,
            b: form.value.b,
            xi: form.value.xi,
            xi_1: form.value.xi_1,
            f_prime: form.value.f_prime,
            tolerance: form.value.tolerance,
            max_iterations: form.value.max_iterations,
            success: response.data.success,
            root: response.data.root,
            message: response.data.message,
            at: new Date().toISOString(),
        });
    } catch (error) {
        result.value = null;
        errorMessage.value = error?.response?.data?.message ?? 'No se pudo calcular la raiz.';
    } finally {
        loading.value = false;
    }
};

const historySummary = (item) => {
    if (['bisection', 'false_position'].includes(item.method)) {
        return `a=${item.a}, b=${item.b}`;
    }

    if (item.method === 'newton') {
        return `xi=${item.xi}, f'(x)=${item.f_prime}`;
    }

    if (item.method === 'secant') {
        return `xi_1=${item.xi_1}, xi=${item.xi}`;
    }

    return '';
};
</script>

<template>
    <Head title="MetNum" />

    <div class="min-h-screen bg-slate-950 text-slate-100">
        <div
            class="absolute inset-0 bg-[radial-gradient(circle_at_top,_rgba(56,189,248,0.18),_transparent_50%)]"
        />

        <div class="relative mx-auto w-full max-w-6xl px-4 py-10 sm:px-6 lg:px-8">
            <div class="mb-8">
                <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
                    MetNum
                </h1>
                <p class="mt-2 max-w-2xl text-sm text-slate-300 sm:text-base">
                    Calculo numerico de raices con Biseccion, Regla Falsa, Newton y Secante.
                </p>
            </div>

            <div class="grid gap-6 lg:grid-cols-3">
                <section class="rounded-xl border border-slate-800 bg-slate-900/80 p-5 shadow-xl lg:col-span-2">
                    <h2 class="text-lg font-medium text-slate-100">Calculo</h2>

                    <form class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="calculate">
                        <label class="sm:col-span-2">
                            <span class="mb-1 block text-sm text-slate-300">Metodo</span>
                            <select
                                v-model="form.method"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                            >
                                <option v-for="option in methodOptions" :key="option.value" :value="option.value">
                                    {{ option.label }}
                                </option>
                            </select>
                        </label>

                        <label class="sm:col-span-2">
                            <span class="mb-1 block text-sm text-slate-300">Funcion f(x)</span>
                            <input
                                v-model="form.function"
                                type="text"
                                placeholder="x^3 - x - 2"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-cyan-400 focus:outline-none"
                                required
                            />
                        </label>

                        <label v-if="usesInterval">
                            <span class="mb-1 block text-sm text-slate-300">a</span>
                            <input
                                v-model.number="form.a"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesInterval"
                            />
                        </label>

                        <label v-if="usesInterval">
                            <span class="mb-1 block text-sm text-slate-300">b</span>
                            <input
                                v-model.number="form.b"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesInterval"
                            />
                        </label>

                        <label v-if="usesNewton || usesSecant">
                            <span class="mb-1 block text-sm text-slate-300">xi</span>
                            <input
                                v-model.number="form.xi"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesNewton || usesSecant"
                            />
                        </label>

                        <label v-if="usesSecant">
                            <span class="mb-1 block text-sm text-slate-300">xi_1</span>
                            <input
                                v-model.number="form.xi_1"
                                type="number"
                                step="any"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                                :required="usesSecant"
                            />
                        </label>

                        <label v-if="usesNewton" class="sm:col-span-2">
                            <span class="mb-1 block text-sm text-slate-300">Funcion derivada f'(x)</span>
                            <input
                                v-model="form.f_prime"
                                type="text"
                                placeholder="3*x^2 - 2"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 placeholder-slate-500 focus:border-cyan-400 focus:outline-none"
                                :required="usesNewton"
                            />
                        </label>

                        <label>
                            <span class="mb-1 block text-sm text-slate-300">Tolerancia</span>
                            <input
                                v-model.number="form.tolerance"
                                type="number"
                                step="0.000001"
                                min="0.000001"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                            />
                        </label>

                        <label>
                            <span class="mb-1 block text-sm text-slate-300">Max iteraciones</span>
                            <input
                                v-model.number="form.max_iterations"
                                type="number"
                                min="1"
                                max="1000"
                                class="w-full rounded-lg border border-slate-700 bg-slate-950 px-3 py-2 text-sm text-slate-100 focus:border-cyan-400 focus:outline-none"
                            />
                        </label>

                        <div class="sm:col-span-2">
                            <button
                                type="submit"
                                :disabled="loading"
                                class="inline-flex w-full items-center justify-center rounded-lg bg-cyan-500 px-4 py-2.5 text-sm font-medium text-slate-950 transition hover:bg-cyan-400 disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
                            >
                                {{ loading ? 'Calculando...' : 'Calcular' }}
                            </button>
                        </div>
                    </form>

                    <p v-if="errorMessage" class="mt-4 rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-200">
                        {{ errorMessage }}
                    </p>

                    <div v-if="hasResult" class="mt-5 rounded-lg border border-slate-800 bg-slate-950/70 p-4">
                        <h3 class="text-sm font-medium text-slate-200">Resultado</h3>
                        <div class="mt-2 grid gap-2 text-sm text-slate-300 sm:grid-cols-2">
                            <p><span class="text-slate-400">Metodo:</span> {{ result.method }}</p>
                            <p><span class="text-slate-400">Exito:</span> {{ result.success ? 'Si' : 'No' }}</p>
                            <p><span class="text-slate-400">Raiz:</span> {{ result.root ?? 'N/A' }}</p>
                            <p><span class="text-slate-400">Iteraciones:</span> {{ result.iterations }}</p>
                            <p><span class="text-slate-400">Tolerancia:</span> {{ result.tolerance }}</p>
                            <p class="sm:col-span-2"><span class="text-slate-400">Mensaje:</span> {{ result.message }}</p>
                        </div>
                    </div>

                    <div v-if="resultSteps.length" class="mt-6 overflow-x-auto rounded-lg border border-slate-800">
                        <table class="min-w-full text-left text-xs sm:text-sm">
                            <thead class="bg-slate-900 text-slate-300">
                                <tr>
                                    <th v-for="column in tableColumns" :key="`head-${column.key}`" class="px-3 py-2">
                                        {{ column.label }}
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in resultSteps"
                                    :key="row.iteration"
                                    class="border-t border-slate-800 text-slate-200"
                                >
                                    <td v-for="column in tableColumns" :key="`row-${row.iteration}-${column.key}`" class="px-3 py-2">
                                        {{ row[column.key] ?? '-' }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <aside class="rounded-xl border border-slate-800 bg-slate-900/80 p-5 shadow-xl">
                    <div class="flex items-center justify-between">
                        <h2 class="text-lg font-medium text-slate-100">Historial</h2>
                        <button
                            type="button"
                            class="text-xs text-slate-300 underline decoration-slate-500 underline-offset-4 hover:text-white"
                            @click="clearHistory"
                        >
                            Limpiar
                        </button>
                    </div>

                    <div class="mt-4 space-y-3">
                        <div
                            v-for="(item, index) in history"
                            :key="`${item.at}-${index}`"
                            class="rounded-lg border border-slate-800 bg-slate-950/60 p-3"
                        >
                            <p class="text-xs text-slate-400">{{ new Date(item.at).toLocaleString() }}</p>
                            <p class="mt-1 text-sm text-slate-200">{{ item.method }} | f(x)={{ item.function }}</p>
                            <p class="mt-1 text-xs text-slate-300">{{ historySummary(item) }}, raiz={{ item.root ?? 'N/A' }}</p>
                            <button
                                type="button"
                                class="mt-2 text-xs text-cyan-300 hover:text-cyan-200"
                                @click="loadHistoryItem(item)"
                            >
                                Cargar
                            </button>
                        </div>

                        <p v-if="history.length === 0" class="text-sm text-slate-400">
                            Todavia no hay calculos guardados.
                        </p>
                    </div>
                </aside>
            </div>
        </div>
    </div>
</template>
