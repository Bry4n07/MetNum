<script setup>
import axios from 'axios';
import { computed, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';

const methodOptions = [
    { value: 'bisection', label: 'Biseccion' },
    { value: 'false_position', label: 'Regla Falsa' },
    { value: 'newton', label: 'Newton' },
    { value: 'secant', label: 'Secante' },
    { value: 'muller', label: 'Muller' },
    { value: 'multiple_roots', label: 'Raices Multiples' },
    { value: 'linear_interpolation', label: 'Interpolacion Lineal' },
    { value: 'lagrange_interpolation', label: 'Interpolacion Lagrange' },
    { value: 'equation_solver', label: 'Ecuaciones 3x3' },
];

const methodMeta = {
    bisection: {
        title: 'Biseccion',
        formula: 'xr = (a + b) / 2',
        note: 'Requiere cambio de signo en [a, b].',
    },
    false_position: {
        title: 'Regla Falsa',
        formula: 'xr = (a*f(b) - b*f(a)) / (f(b) - f(a))',
        note: 'Requiere cambio de signo en [a, b].',
    },
    newton: {
        title: 'Newton',
        formula: "xr = xi - (f(xi) / f'(xi))",
        note: "Necesita f(x) y f'(x).",
    },
    secant: {
        title: 'Secante',
        formula: 'xr = xi - (f(xi)*(xi_1 - xi)) / (f(xi_1) - f(xi))',
        note: 'No requiere derivada explicita.',
    },
    muller: {
        title: 'Muller',
        formula: 'x3 = x2 + (-2*c / denominador)',
        note: 'Detiene si aparece raiz compleja o denominador cero.',
    },
    multiple_roots: {
        title: 'Raices Multiples',
        formula: "xr = xi - (f(xi)*f'(xi)) / ((f'(xi))^2 - f(xi)*f''(xi))",
        note: 'Permite hasta 4 valores iniciales independientes.',
    },
    linear_interpolation: {
        title: 'Interpolacion Lineal',
        formula: 'y = ((x - x1)/(x2 - x1))*(y2 - y1) + y1',
        note: 'Usa dos puntos para estimar y en x.',
    },
    lagrange_interpolation: {
        title: 'Interpolacion de Lagrange',
        formula: 'f(x) = ((x - x1)/(x0 - x1))*y0 + ((x - x0)/(x1 - x0))*y1',
        note: 'Forma de 2 puntos con L0 y L1.',
    },
    equation_solver: {
        title: 'Gauss-Seidel 3x3',
        formula: 'x,y,z se actualizan en secuencia por iteracion.',
        note: 'Detiene cuando Ex, Ey y Ez cumplen tolerancia.',
    },
};

const form = ref({
    method: 'bisection',
    function: '',
    a: '',
    b: '',
    xi: '',
    xi_1: '',
    x0: '',
    x1: '',
    x2: '',
    x: '',
    y0: '',
    y1: '',
    y2: '',
    a11: '',
    a12: '',
    a13: '',
    b1: '',
    a21: '',
    a22: '',
    a23: '',
    b2: '',
    a31: '',
    a32: '',
    a33: '',
    b3: '',
    z0: '',
    f_prime: '',
    f_double_prime: '',
    x0_1: '',
    x0_2: '',
    x0_3: '',
    x0_4: '',
    tolerance: 0.001,
    max_iterations: 100,
});

const loading = ref(false);
const errorMessage = ref('');
const result = ref(null);
const history = ref([]);
const historyStorageKey = 'metnum-history-v1';

const hasResult = computed(() => result.value !== null);
const resultSteps = computed(() => result.value?.steps ?? result.value?.iterations ?? []);
const usesInterval = computed(() => ['bisection', 'false_position'].includes(form.value.method));
const usesNewton = computed(() => form.value.method === 'newton');
const usesSecant = computed(() => form.value.method === 'secant');
const usesMuller = computed(() => form.value.method === 'muller');
const usesMultipleRoots = computed(() => form.value.method === 'multiple_roots');
const usesLinearInterpolation = computed(() => form.value.method === 'linear_interpolation');
const usesLagrangeInterpolation = computed(() => form.value.method === 'lagrange_interpolation');
const usesInterpolation = computed(() => usesLinearInterpolation.value || usesLagrangeInterpolation.value);
const usesEquationSolver = computed(() => form.value.method === 'equation_solver');
const usesFunctionField = computed(() => !usesInterpolation.value && !usesEquationSolver.value);
const isMultipleRootsResult = computed(() => result.value?.method === 'multiple_roots');
const isInterpolationResult = computed(() => ['linear_interpolation', 'lagrange_interpolation'].includes(result.value?.method));
const isEquationSolverResult = computed(() => result.value?.method === 'equation_solver');
const multipleResults = computed(() => result.value?.results ?? []);
const multipleRootsScanPoints = computed(() => (isMultipleRootsResult.value ? (result.value?.scan_points ?? []) : []));
const multipleRootsDetectedPairs = computed(() => (isMultipleRootsResult.value ? (result.value?.detected_pairs ?? []) : []));
const multipleRootsSuggestedInitialValues = computed(() => (isMultipleRootsResult.value ? (result.value?.suggested_initial_values ?? []) : []));
const selectedMethodMeta = computed(() => methodMeta[form.value.method] ?? methodMeta.bisection);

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
        muller: [
            { key: 'iteration', label: 'i' },
            { key: 'x0', label: 'x0' },
            { key: 'x1', label: 'x1' },
            { key: 'x2', label: 'x2' },
            { key: 'f_x0', label: 'f(x0)' },
            { key: 'f_x1', label: 'f(x1)' },
            { key: 'f_x2', label: 'f(x2)' },
            { key: 'h0', label: 'h0' },
            { key: 'h1', label: 'h1' },
            { key: 'd0', label: 'd0' },
            { key: 'd1', label: 'd1' },
            { key: 'a', label: 'a' },
            { key: 'b', label: 'b' },
            { key: 'c', label: 'c' },
            { key: 'x3', label: 'x3' },
            { key: 'err', label: 'Err' },
        ],
        linear_interpolation: [
            { key: 'x', label: 'x' },
            { key: 'x1', label: 'x1' },
            { key: 'y1', label: 'y1' },
            { key: 'x2', label: 'x2' },
            { key: 'y2', label: 'y2' },
            { key: 'y', label: 'y' },
        ],
        lagrange_interpolation: [
            { key: 'i', label: 'i' },
            { key: 'x0', label: 'x0' },
            { key: 'y0', label: 'y0' },
            { key: 'x1', label: 'x1' },
            { key: 'y1', label: 'y1' },
            { key: 'l0', label: 'L0' },
            { key: 'l1', label: 'L1' },
            { key: 'f_x', label: 'f(x)' },
        ],
        equation_solver: [
            { key: 'iteration', label: 'i' },
            { key: 'x', label: 'x' },
            { key: 'y', label: 'y' },
            { key: 'z', label: 'z' },
            { key: 'ex', label: 'Ex' },
            { key: 'ey', label: 'Ey' },
            { key: 'ez', label: 'Ez' },
        ],
    };

    return map[result.value?.method] ?? map.bisection;
});

const multipleRootsChartPoints = computed(() => (isMultipleRootsResult.value ? (result.value?.chart_points ?? []) : []));
const chartWidth = 640;
const chartHeight = 260;
const chartPadding = 26;
const chartBounds = computed(() => {
    const points = multipleRootsChartPoints.value;

    if (!points.length) {
        return { minX: -1, maxX: 1, minY: -1, maxY: 1 };
    }

    let minX = points[0].x;
    let maxX = points[0].x;
    let minY = points[0].y;
    let maxY = points[0].y;

    for (const point of points) {
        if (point.x < minX) minX = point.x;
        if (point.x > maxX) maxX = point.x;
        if (point.y < minY) minY = point.y;
        if (point.y > maxY) maxY = point.y;
    }

    if (minX === maxX) {
        minX -= 1;
        maxX += 1;
    }

    if (minY === maxY) {
        minY -= 1;
        maxY += 1;
    }

    return { minX, maxX, minY, maxY };
});

const mapChartX = (x) => {
    const { minX, maxX } = chartBounds.value;
    return chartPadding + ((x - minX) / (maxX - minX)) * (chartWidth - (chartPadding * 2));
};

const mapChartY = (y) => {
    const { minY, maxY } = chartBounds.value;
    return chartHeight - chartPadding - ((y - minY) / (maxY - minY)) * (chartHeight - (chartPadding * 2));
};

const chartPolyline = computed(() => multipleRootsChartPoints.value
    .map((point) => `${mapChartX(point.x)},${mapChartY(point.y)}`)
    .join(' '));

const zeroAxisY = computed(() => {
    const { minY, maxY } = chartBounds.value;

    if (0 < minY || 0 > maxY) {
        return null;
    }

    return mapChartY(0);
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
        x0: item.x0,
        x1: item.x1,
        x2: item.x2,
        x: item.x,
        y0: item.y0,
        y1: item.y1,
        y2: item.y2,
        a11: item.a11,
        a12: item.a12,
        a13: item.a13,
        b1: item.b1,
        a21: item.a21,
        a22: item.a22,
        a23: item.a23,
        b2: item.b2,
        a31: item.a31,
        a32: item.a32,
        a33: item.a33,
        b3: item.b3,
        z0: item.z0,
        f_prime: item.f_prime,
        f_double_prime: item.f_double_prime,
        x0_1: item.x0_1,
        x0_2: item.x0_2,
        x0_3: item.x0_3,
        x0_4: item.x0_4,
        tolerance: item.tolerance,
        max_iterations: item.max_iterations,
    };
};

const clearHistory = () => {
    history.value = [];
    localStorage.removeItem(historyStorageKey);
};

const formatNumberDisplay = (value) => {
    if (typeof value !== 'number' || !Number.isFinite(value)) {
        return value;
    }

    return value.toFixed(4);
};

const formatDisplayValue = (value) => {
    if (value === null || value === undefined || value === '') {
        return '-';
    }

    if (typeof value === 'number') {
        return formatNumberDisplay(value);
    }

    return value;
};

const formatTableCell = (value, key) => {
    if (value === null || value === undefined || value === '') {
        return '-';
    }

    if (key === 'iteration' || key === 'i') {
        return value;
    }

    return formatDisplayValue(value);
};

const buildPayload = () => {
    const base = {
        method: form.value.method,
    };

    const withToleranceAndIterations = {
        ...base,
        tolerance: form.value.tolerance,
        max_iterations: form.value.max_iterations,
    };

    switch (form.value.method) {
        case 'bisection':
        case 'false_position':
            return {
                ...withToleranceAndIterations,
                function: form.value.function,
                a: form.value.a,
                b: form.value.b,
            };
        case 'newton':
            return {
                ...withToleranceAndIterations,
                function: form.value.function,
                f_prime: form.value.f_prime,
                xi: form.value.xi,
            };
        case 'secant':
            return {
                ...withToleranceAndIterations,
                function: form.value.function,
                xi_1: form.value.xi_1,
                xi: form.value.xi,
            };
        case 'muller':
            return {
                ...withToleranceAndIterations,
                function: form.value.function,
                x0: form.value.x0,
                x1: form.value.x1,
                x2: form.value.x2,
            };
        case 'multiple_roots':
            return {
                ...withToleranceAndIterations,
                function: form.value.function,
                f_prime: form.value.f_prime,
                f_double_prime: form.value.f_double_prime,
                x0_1: form.value.x0_1,
                x0_2: form.value.x0_2,
                x0_3: form.value.x0_3,
                x0_4: form.value.x0_4,
            };
        case 'linear_interpolation':
            return {
                ...base,
                x: form.value.x,
                x1: form.value.x1,
                y1: form.value.y1,
                x2: form.value.x2,
                y2: form.value.y2,
            };
        case 'lagrange_interpolation':
            return {
                ...base,
                x: form.value.x,
                x0: form.value.x0,
                y0: form.value.y0,
                x1: form.value.x1,
                y1: form.value.y1,
            };
        case 'equation_solver':
            return {
                ...withToleranceAndIterations,
                a11: form.value.a11,
                a12: form.value.a12,
                a13: form.value.a13,
                b1: form.value.b1,
                a21: form.value.a21,
                a22: form.value.a22,
                a23: form.value.a23,
                b2: form.value.b2,
                a31: form.value.a31,
                a32: form.value.a32,
                a33: form.value.a33,
                b3: form.value.b3,
                x0: form.value.x0,
                y0: form.value.y0,
                z0: form.value.z0,
            };
        default:
            return withToleranceAndIterations;
    }
};

const calculate = async () => {
    loading.value = true;
    errorMessage.value = '';
    const payload = buildPayload();

    try {
        const response = await axios.post('/metnum/calculate', payload);
        result.value = response.data;

        addToHistory({
            method: form.value.method,
            function: form.value.function,
            a: form.value.a,
            b: form.value.b,
            xi: form.value.xi,
            xi_1: form.value.xi_1,
            x0: form.value.x0,
            x1: form.value.x1,
            x2: form.value.x2,
            x: form.value.x,
            y0: form.value.y0,
            y1: form.value.y1,
            y2: form.value.y2,
            a11: form.value.a11,
            a12: form.value.a12,
            a13: form.value.a13,
            b1: form.value.b1,
            a21: form.value.a21,
            a22: form.value.a22,
            a23: form.value.a23,
            b2: form.value.b2,
            a31: form.value.a31,
            a32: form.value.a32,
            a33: form.value.a33,
            b3: form.value.b3,
            z0: form.value.z0,
            f_prime: form.value.f_prime,
            f_double_prime: form.value.f_double_prime,
            x0_1: form.value.x0_1,
            x0_2: form.value.x0_2,
            x0_3: form.value.x0_3,
            x0_4: form.value.x0_4,
            tolerance: form.value.tolerance,
            max_iterations: form.value.max_iterations,
            success: response.data.success,
            root: response.data.root
                ?? response.data.results?.[0]?.root
                ?? response.data.y
                ?? (
                    response.data.solution
                        ? `(${response.data.solution.x}, ${response.data.solution.y}, ${response.data.solution.z})`
                        : null
                ),
            solution: response.data.solution ?? null,
            message: response.data.message,
            at: new Date().toISOString(),
        });
    } catch (error) {
        result.value = null;
        const validationErrors = error?.response?.data?.errors;

        if (validationErrors && typeof validationErrors === 'object') {
            const firstFieldErrors = Object.values(validationErrors)[0];
            errorMessage.value = Array.isArray(firstFieldErrors)
                ? firstFieldErrors[0]
                : String(firstFieldErrors);
        } else {
            errorMessage.value = error?.response?.data?.message ?? 'No se pudo realizar el calculo.';
        }
    } finally {
        loading.value = false;
    }
};

const historySummary = (item) => {
    if (['bisection', 'false_position'].includes(item.method)) {
        return `a=${formatDisplayValue(item.a)}, b=${formatDisplayValue(item.b)}`;
    }

    if (item.method === 'newton') {
        return `xi=${formatDisplayValue(item.xi)}, f'(x)=${item.f_prime}`;
    }

    if (item.method === 'secant') {
        return `xi_1=${formatDisplayValue(item.xi_1)}, xi=${formatDisplayValue(item.xi)}`;
    }

    if (item.method === 'muller') {
        return `x0=${formatDisplayValue(item.x0)}, x1=${formatDisplayValue(item.x1)}, x2=${formatDisplayValue(item.x2)}`;
    }

    if (item.method === 'multiple_roots') {
        return `x0=[${[item.x0_1, item.x0_2, item.x0_3, item.x0_4]
            .filter((value) => value !== '' && value !== null && value !== undefined)
            .map((value) => formatDisplayValue(value))
            .join(', ')}]`;
    }

    if (item.method === 'linear_interpolation') {
        return `x=${formatDisplayValue(item.x)}, x1=${formatDisplayValue(item.x1)}, y1=${formatDisplayValue(item.y1)}, x2=${formatDisplayValue(item.x2)}, y2=${formatDisplayValue(item.y2)}`;
    }

    if (item.method === 'lagrange_interpolation') {
        return `x=${formatDisplayValue(item.x)}, x0=${formatDisplayValue(item.x0)}, y0=${formatDisplayValue(item.y0)}, x1=${formatDisplayValue(item.x1)}, y1=${formatDisplayValue(item.y1)}`;
    }

    if (item.method === 'equation_solver') {
        return `x0=${formatDisplayValue(item.x0 ?? 0)}, y0=${formatDisplayValue(item.y0 ?? 0)}, z0=${formatDisplayValue(item.z0 ?? 0)}`;
    }

    return '';
};
</script>

<template>
    <Head title="MetNum" />

    <div class="min-h-screen bg-[#F7F9F8] text-[#1F2A2A]">
        <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
            <section class="rounded-xl border border-[#E3E8E7] bg-[#FFFFFF] p-5 shadow-sm sm:p-6">
                <div class="flex flex-col gap-4">
                    <div class="flex flex-col gap-2">
                        <h1 class="text-3xl font-semibold leading-tight text-[#1F2A2A] sm:text-4xl">MetNum</h1>
                        <p class="max-w-3xl text-sm text-[#5F6B6B] sm:text-base">
                            Laboratorio numerico para raices, interpolacion y sistemas lineales. El flujo conserva historial temporal y muestra iteraciones para analisis academico.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <span
                            v-for="option in methodOptions"
                            :key="`badge-${option.value}`"
                            class="rounded-full border border-[#E3E8E7] bg-[#F7F9F8] px-3 py-1 text-xs font-medium text-[#2F6F6D]"
                        >
                            {{ option.label }}
                        </span>
                    </div>
                </div>
            </section>

            <div class="mt-6 grid gap-6 xl:grid-cols-12">
                <section class="xl:col-span-8">
                    <article class="rounded-xl border border-[#E3E8E7] bg-[#FFFFFF] p-5 shadow-sm sm:p-6">
                        <div class="mb-4 flex items-center justify-between gap-3">
                            <h2 class="text-lg font-semibold text-[#1F2A2A]">Calculo</h2>
                            <span class="rounded-full bg-[#4E908D]/10 px-3 py-1 text-xs font-semibold text-[#2F6F6D]">
                                Tolerancia por defecto: 0.001
                            </span>
                        </div>

                        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="calculate">
                            <label class="sm:col-span-2">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">Metodo</span>
                                <select
                                    v-model="form.method"
                                    class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none ring-0 transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20"
                                >
                                    <option v-for="option in methodOptions" :key="option.value" :value="option.value">
                                        {{ option.label }}
                                    </option>
                                </select>
                            </label>

                            <label v-if="usesFunctionField" class="sm:col-span-2">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">Funcion f(x)</span>
                                <input
                                    v-model="form.function"
                                    type="text"
                                    placeholder="x^3 - x - 2"
                                    class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20"
                                    :required="usesFunctionField"
                                />
                            </label>

                            <label v-if="usesInterpolation" class="sm:col-span-2">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">x</span>
                                <input
                                    v-model.number="form.x"
                                    type="number"
                                    step="any"
                                    class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20"
                                    :required="usesInterpolation"
                                />
                            </label>

                            <template v-if="usesEquationSolver">
                                <label v-for="field in ['a11', 'a12', 'a13', 'b1', 'a21', 'a22', 'a23', 'b2', 'a31', 'a32', 'a33', 'b3']" :key="field">
                                    <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">{{ field }}</span>
                                    <input
                                        v-model.number="form[field]"
                                        type="number"
                                        step="any"
                                        class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20"
                                        :required="usesEquationSolver"
                                    />
                                </label>

                                <label>
                                    <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">x0 (opcional)</span>
                                    <input v-model.number="form.x0" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" />
                                </label>
                                <label>
                                    <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">y0 (opcional)</span>
                                    <input v-model.number="form.y0" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" />
                                </label>
                                <label>
                                    <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">z0 (opcional)</span>
                                    <input v-model.number="form.z0" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" />
                                </label>
                            </template>

                            <label v-if="usesInterval">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">a</span>
                                <input v-model.number="form.a" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesInterval" />
                            </label>

                            <label v-if="usesInterval">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">b</span>
                                <input v-model.number="form.b" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesInterval" />
                            </label>

                            <label v-if="usesNewton || usesSecant">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">xi</span>
                                <input v-model.number="form.xi" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesNewton || usesSecant" />
                            </label>

                            <label v-if="usesSecant">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">xi_1</span>
                                <input v-model.number="form.xi_1" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesSecant" />
                            </label>

                            <label v-if="usesMuller">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">x0</span>
                                <input v-model.number="form.x0" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesMuller" />
                            </label>

                            <label v-if="usesMuller || usesLinearInterpolation || usesLagrangeInterpolation">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">x1</span>
                                <input v-model.number="form.x1" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesMuller || usesLinearInterpolation || usesLagrangeInterpolation" />
                            </label>

                            <label v-if="usesMuller || usesLinearInterpolation">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">x2</span>
                                <input v-model.number="form.x2" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesMuller || usesLinearInterpolation" />
                            </label>

                            <label v-if="usesLinearInterpolation || usesLagrangeInterpolation">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">y1</span>
                                <input v-model.number="form.y1" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesLinearInterpolation || usesLagrangeInterpolation" />
                            </label>

                            <label v-if="usesLinearInterpolation">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">y2</span>
                                <input v-model.number="form.y2" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesLinearInterpolation" />
                            </label>

                            <label v-if="usesLagrangeInterpolation">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">x0</span>
                                <input v-model.number="form.x0" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesLagrangeInterpolation" />
                            </label>

                            <label v-if="usesLagrangeInterpolation">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">y0</span>
                                <input v-model.number="form.y0" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesLagrangeInterpolation" />
                            </label>

                            <label v-if="usesNewton || usesMultipleRoots" class="sm:col-span-2">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">Funcion derivada f'(x)</span>
                                <input v-model="form.f_prime" type="text" placeholder="3*x^2 - 2" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesNewton || usesMultipleRoots" />
                            </label>

                            <label v-if="usesMultipleRoots" class="sm:col-span-2">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">Funcion segunda derivada f''(x)</span>
                                <input v-model="form.f_double_prime" type="text" placeholder="6*x" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" :required="usesMultipleRoots" />
                            </label>

                            <label v-if="usesMultipleRoots">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">x0_1</span>
                                <input v-model.number="form.x0_1" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" />
                            </label>

                            <label v-if="usesMultipleRoots">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">x0_2</span>
                                <input v-model.number="form.x0_2" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" />
                            </label>

                            <label v-if="usesMultipleRoots">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">x0_3</span>
                                <input v-model.number="form.x0_3" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" />
                            </label>

                            <label v-if="usesMultipleRoots">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">x0_4</span>
                                <input v-model.number="form.x0_4" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20" />
                            </label>

                            <label v-if="!usesInterpolation">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">Tolerancia</span>
                                <input
                                    v-model.number="form.tolerance"
                                    type="number"
                                    step="0.000001"
                                    min="0.000001"
                                    class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20"
                                />
                            </label>

                            <label v-if="!usesInterpolation">
                                <span class="mb-1 block text-sm font-medium text-[#5F6B6B]">Max iteraciones</span>
                                <input
                                    v-model.number="form.max_iterations"
                                    type="number"
                                    min="1"
                                    max="1000"
                                    class="w-full rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-sm text-[#1F2A2A] outline-none transition focus:border-[#4E908D] focus:ring-2 focus:ring-[#4E908D]/20"
                                />
                            </label>

                            <div class="sm:col-span-2">
                                <button
                                    type="submit"
                                    :disabled="loading"
                                    class="inline-flex w-full items-center justify-center rounded-lg bg-[#2F6F6D] px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-[#4E908D] disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
                                >
                                    {{ loading ? 'Calculando...' : 'Calcular' }}
                                </button>
                            </div>
                        </form>
                    </article>

                    <article v-if="errorMessage" class="mt-4 rounded-xl border border-[#C24141]/30 bg-[#C24141]/10 p-4">
                        <p class="text-sm font-medium text-[#C24141]">{{ errorMessage }}</p>
                    </article>

                    <article v-if="loading" class="mt-4 rounded-xl border border-[#E3E8E7] bg-[#FFFFFF] p-5 shadow-sm">
                        <p class="text-sm font-medium text-[#2F6F6D]">Procesando metodo {{ selectedMethodMeta.title }}...</p>
                        <p class="mt-1 text-xs text-[#5F6B6B]">Se estan evaluando iteraciones y validaciones numericas.</p>
                    </article>

                    <article v-else-if="!hasResult" class="mt-4 rounded-xl border border-dashed border-[#E3E8E7] bg-[#FFFFFF] p-6 text-center">
                        <h3 class="text-base font-semibold text-[#1F2A2A]">Sin resultados aun</h3>
                        <p class="mt-2 text-sm text-[#5F6B6B]">
                            Completa el formulario del metodo seleccionado y presiona Calcular para ver resultados, iteraciones y tablas.
                        </p>
                    </article>

                    <article v-else class="mt-4 rounded-xl border border-[#E3E8E7] bg-[#FFFFFF] p-5 shadow-sm">
                        <h3 class="text-base font-semibold text-[#1F2A2A]">Resultado</h3>

                        <div v-if="!isMultipleRootsResult && !isInterpolationResult && !isEquationSolverResult" class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                            <p><span class="text-[#5F6B6B]">Metodo:</span> {{ result.method }}</p>
                            <p><span class="text-[#5F6B6B]">Exito:</span> <span :class="result.success ? 'text-[#2E8B57]' : 'text-[#D97706]'">{{ result.success ? 'Si' : 'No' }}</span></p>
                            <p><span class="text-[#5F6B6B]">Raiz:</span> {{ result.root === null ? 'N/A' : formatDisplayValue(result.root) }}</p>
                            <p><span class="text-[#5F6B6B]">Iteraciones:</span> {{ result.iterations }}</p>
                            <p><span class="text-[#5F6B6B]">Tolerancia:</span> {{ formatDisplayValue(result.tolerance) }}</p>
                            <p v-if="result.success === false && result.message" class="sm:col-span-2"><span class="text-[#5F6B6B]">Mensaje:</span> {{ result.message }}</p>
                        </div>

                        <div v-else-if="isInterpolationResult" class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                            <p><span class="text-[#5F6B6B]">Metodo:</span> {{ result.method }}</p>
                            <p><span class="text-[#5F6B6B]">Exito:</span> <span :class="result.success ? 'text-[#2E8B57]' : 'text-[#D97706]'">{{ result.success ? 'Si' : 'No' }}</span></p>
                            <p><span class="text-[#5F6B6B]">x:</span> {{ formatDisplayValue(result.x) }}</p>
                            <p><span class="text-[#5F6B6B]">y:</span> {{ result.y === null ? 'N/A' : formatDisplayValue(result.y) }}</p>
                            <p><span class="text-[#5F6B6B]">Filas:</span> {{ resultSteps.length }}</p>
                            <p v-if="result.success === false && result.message" class="sm:col-span-2"><span class="text-[#5F6B6B]">Mensaje:</span> {{ result.message }}</p>
                        </div>

                        <div v-else-if="isEquationSolverResult" class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                            <p><span class="text-[#5F6B6B]">Metodo:</span> {{ result.method }}</p>
                            <p><span class="text-[#5F6B6B]">Exito:</span> <span :class="result.success ? 'text-[#2E8B57]' : 'text-[#D97706]'">{{ result.success ? 'Si' : 'No' }}</span></p>
                            <p><span class="text-[#5F6B6B]">x:</span> {{ result.solution?.x === undefined ? 'N/A' : formatDisplayValue(result.solution?.x) }}</p>
                            <p><span class="text-[#5F6B6B]">y:</span> {{ result.solution?.y === undefined ? 'N/A' : formatDisplayValue(result.solution?.y) }}</p>
                            <p><span class="text-[#5F6B6B]">z:</span> {{ result.solution?.z === undefined ? 'N/A' : formatDisplayValue(result.solution?.z) }}</p>
                            <p><span class="text-[#5F6B6B]">Tolerancia:</span> {{ formatDisplayValue(result.tolerance) }}</p>
                            <p><span class="text-[#5F6B6B]">Iteraciones:</span> {{ resultSteps.length }}</p>
                            <p v-if="result.success === false && result.message" class="sm:col-span-2"><span class="text-[#5F6B6B]">Mensaje:</span> {{ result.message }}</p>
                        </div>

                        <div v-else class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                            <p><span class="text-[#5F6B6B]">Metodo:</span> {{ result.method }}</p>
                            <p><span class="text-[#5F6B6B]">Exito global:</span> <span :class="result.success ? 'text-[#2E8B57]' : 'text-[#D97706]'">{{ result.success ? 'Si' : 'No' }}</span></p>
                            <p><span class="text-[#5F6B6B]">Tolerancia:</span> {{ formatDisplayValue(result.tolerance) }}</p>
                            <p><span class="text-[#5F6B6B]">Tablas generadas:</span> {{ multipleResults.length }}</p>
                            <p v-if="result.success === false && result.message" class="sm:col-span-2"><span class="text-[#5F6B6B]">Mensaje:</span> {{ result.message }}</p>
                        </div>
                    </article>

                    <article v-if="isMultipleRootsResult && multipleRootsScanPoints.length" class="mt-4 rounded-xl border border-[#E3E8E7] bg-[#FFFFFF] p-5 shadow-sm">
                        <h3 class="mb-3 text-base font-semibold text-[#1F2A2A]">Tabla de búsqueda (-9 a 9)</h3>
                        <div class="overflow-x-auto rounded-lg border border-[#E3E8E7]">
                            <table class="min-w-full text-left text-xs sm:text-sm">
                                <thead class="bg-[#F7F9F8] text-[#5F6B6B]">
                                    <tr>
                                        <th class="px-3 py-2 font-semibold">x</th>
                                        <th class="px-3 py-2 font-semibold">f(x)</th>
                                        <th class="px-3 py-2 font-semibold">signo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr
                                        v-for="point in multipleRootsScanPoints"
                                        :key="`scan-${point.x}`"
                                        class="border-t border-[#E3E8E7] text-[#1F2A2A]"
                                    >
                                        <td class="whitespace-nowrap px-3 py-2">{{ point.x }}</td>
                                        <td class="whitespace-nowrap px-3 py-2">{{ point.fx === null ? 'N/A' : formatDisplayValue(point.fx) }}</td>
                                        <td class="whitespace-nowrap px-3 py-2">{{ point.sign }}</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                            <p>
                                <span class="text-[#5F6B6B]">Pares detectados:</span>
                                {{
                                    multipleRootsDetectedPairs.length
                                        ? multipleRootsDetectedPairs.map((pair) => `(${pair.from}, ${pair.to})`).join(', ')
                                        : 'Ninguno'
                                }}
                            </p>
                            <p>
                                <span class="text-[#5F6B6B]">xi sugeridos:</span>
                                {{
                                    multipleRootsSuggestedInitialValues.length
                                        ? multipleRootsSuggestedInitialValues.map((value) => formatDisplayValue(value)).join(', ')
                                        : 'Ninguno'
                                }}
                            </p>
                        </div>
                    </article>

                    <article v-if="!isMultipleRootsResult && resultSteps.length" class="mt-4 rounded-xl border border-[#E3E8E7] bg-[#FFFFFF] p-5 shadow-sm">
                        <h3 class="mb-3 text-base font-semibold text-[#1F2A2A]">Tabla de iteraciones</h3>
                        <div class="overflow-x-auto rounded-lg border border-[#E3E8E7]">
                            <table class="min-w-full text-left text-xs sm:text-sm">
                                <thead class="bg-[#F7F9F8] text-[#5F6B6B]">
                                    <tr>
                                        <th v-for="column in tableColumns" :key="`head-${column.key}`" class="px-3 py-2 font-semibold">
                                            {{ column.label }}
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="row in resultSteps" :key="`row-${row.iteration ?? row.i ?? row.x}`" class="border-t border-[#E3E8E7] text-[#1F2A2A]">
                                        <td v-for="column in tableColumns" :key="`cell-${column.key}`" class="whitespace-nowrap px-3 py-2">
                                            {{ formatTableCell(row[column.key], column.key) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </article>

                    <section v-if="isMultipleRootsResult && multipleResults.length" class="mt-4 space-y-4">
                        <article
                            v-for="(run, index) in multipleResults"
                            :key="`mr-${index}`"
                            class="rounded-xl border border-[#E3E8E7] bg-[#FFFFFF] p-5 shadow-sm"
                        >
                            <div class="mb-3 flex flex-wrap items-center gap-3 text-sm">
                                <span class="rounded-full bg-[#F7F9F8] px-3 py-1 text-[#2F6F6D]">Inicial: {{ formatDisplayValue(run.initial_value) }}</span>
                                <span class="rounded-full px-3 py-1" :class="run.success ? 'bg-[#2E8B57]/10 text-[#2E8B57]' : 'bg-[#D97706]/10 text-[#D97706]'">
                                    {{ run.success ? 'Convergente' : 'Sin convergencia' }}
                                </span>
                                <span class="rounded-full bg-[#F7F9F8] px-3 py-1 text-[#1F2A2A]">Raiz: {{ run.root === null ? 'N/A' : formatDisplayValue(run.root) }}</span>
                            </div>
                            <p v-if="run.success === false && run.message" class="mb-3 text-xs text-[#5F6B6B]">{{ run.message }}</p>

                            <div class="overflow-x-auto rounded-lg border border-[#E3E8E7]">
                                <table class="min-w-full text-left text-xs sm:text-sm">
                                    <thead class="bg-[#F7F9F8] text-[#5F6B6B]">
                                        <tr>
                                            <th class="px-3 py-2">i</th>
                                            <th class="px-3 py-2">xi</th>
                                            <th class="px-3 py-2">f(xi)</th>
                                            <th class="px-3 py-2">f'(xi)</th>
                                            <th class="px-3 py-2">f''(xi)</th>
                                            <th class="px-3 py-2">xr</th>
                                            <th class="px-3 py-2">T</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr
                                            v-for="row in run.iterations"
                                            :key="`mr-row-${index}-${row.iteration}`"
                                            class="border-t border-[#E3E8E7] text-[#1F2A2A]"
                                        >
                                            <td class="whitespace-nowrap px-3 py-2">{{ row.iteration }}</td>
                                            <td class="whitespace-nowrap px-3 py-2">{{ formatDisplayValue(row.xi) }}</td>
                                            <td class="whitespace-nowrap px-3 py-2">{{ formatDisplayValue(row.f_xi) }}</td>
                                            <td class="whitespace-nowrap px-3 py-2">{{ formatDisplayValue(row.f_prime_xi) }}</td>
                                            <td class="whitespace-nowrap px-3 py-2">{{ formatDisplayValue(row.f_double_prime_xi) }}</td>
                                            <td class="whitespace-nowrap px-3 py-2">{{ formatDisplayValue(row.xr) }}</td>
                                            <td class="whitespace-nowrap px-3 py-2">{{ formatDisplayValue(row.t) }}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </article>
                    </section>

                    <article v-if="isMultipleRootsResult && multipleRootsChartPoints.length" class="mt-4 rounded-xl border border-[#E3E8E7] bg-[#FFFFFF] p-5 shadow-sm">
                        <h3 class="mb-3 text-base font-semibold text-[#1F2A2A]">Grafica f(x)</h3>
                        <svg viewBox="0 0 640 260" class="h-64 w-full rounded-lg border border-[#E3E8E7] bg-[#F7F9F8]">
                            <rect x="0" y="0" width="640" height="260" fill="transparent" />
                            <line
                                :x1="chartPadding"
                                :y1="chartHeight - chartPadding"
                                :x2="chartWidth - chartPadding"
                                :y2="chartHeight - chartPadding"
                                stroke="#E3E8E7"
                                stroke-width="1"
                            />
                            <line
                                :x1="chartPadding"
                                :y1="chartPadding"
                                :x2="chartPadding"
                                :y2="chartHeight - chartPadding"
                                stroke="#E3E8E7"
                                stroke-width="1"
                            />
                            <line
                                v-if="zeroAxisY !== null"
                                :x1="chartPadding"
                                :y1="zeroAxisY"
                                :x2="chartWidth - chartPadding"
                                :y2="zeroAxisY"
                                stroke="#D97706"
                                stroke-dasharray="4 3"
                                stroke-width="1"
                            />
                            <polyline :points="chartPolyline" fill="none" stroke="#2F6F6D" stroke-width="2" />
                        </svg>
                    </article>
                </section>

                <aside class="space-y-6 xl:col-span-4">
                    <article class="rounded-xl border border-[#E3E8E7] bg-[#FFFFFF] p-5 shadow-sm">
                        <h3 class="text-base font-semibold text-[#1F2A2A]">Formula activa</h3>
                        <p class="mt-3 rounded-lg bg-[#F7F9F8] px-3 py-2 font-mono text-xs text-[#1F2A2A] sm:text-sm">
                            {{ selectedMethodMeta.formula }}
                        </p>
                        <p class="mt-2 text-xs text-[#5F6B6B]">{{ selectedMethodMeta.note }}</p>

                        <div class="mt-4 rounded-lg border border-[#E3E8E7] bg-[#F7F9F8] p-3">
                            <h4 class="text-sm font-semibold text-[#2F6F6D]">Ayuda de sintaxis</h4>
                            <ul class="mt-2 space-y-1 text-xs text-[#5F6B6B]">
                                <li>Usa * para multiplicar: <span class="font-mono text-[#1F2A2A]">2*x</span></li>
                                <li>Usa ^ para potencias: <span class="font-mono text-[#1F2A2A]">x^2</span></li>
                                <li>Funciones: <span class="font-mono text-[#1F2A2A]">sin(x), cos(x), sqrt(x), pow(x,2)</span></li>
                            </ul>
                        </div>
                    </article>

                    <article class="rounded-xl border border-[#E3E8E7] bg-[#FFFFFF] p-5 shadow-sm">
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <h3 class="text-base font-semibold text-[#1F2A2A]">Historial</h3>
                            <button
                                type="button"
                                class="rounded-md border border-[#E3E8E7] px-2.5 py-1 text-xs font-medium text-[#5F6B6B] transition hover:border-[#4E908D] hover:text-[#2F6F6D]"
                                @click="clearHistory"
                            >
                                Limpiar
                            </button>
                        </div>

                        <div class="space-y-3">
                            <article
                                v-for="(item, index) in history"
                                :key="`${item.at}-${index}`"
                                class="rounded-lg border border-[#E3E8E7] bg-[#F7F9F8] p-3"
                            >
                                <p class="text-[11px] text-[#5F6B6B]">{{ new Date(item.at).toLocaleString() }}</p>
                                <p class="mt-1 text-sm font-medium text-[#1F2A2A]">{{ item.method }}</p>
                                <p class="mt-1 text-xs text-[#5F6B6B]">{{ historySummary(item) }}</p>
                                <p class="mt-1 text-xs" :class="item.success ? 'text-[#2E8B57]' : 'text-[#D97706]'">
                                    {{ item.success ? 'Exito' : 'Sin convergencia' }} | Resultado: {{ item.root === null ? 'N/A' : formatDisplayValue(item.root) }}
                                </p>
                                <button
                                    type="button"
                                    class="mt-2 rounded-md bg-[#2F6F6D] px-2.5 py-1 text-xs font-semibold text-white transition hover:bg-[#4E908D]"
                                    @click="loadHistoryItem(item)"
                                >
                                    Cargar
                                </button>
                            </article>

                            <p v-if="history.length === 0" class="rounded-lg border border-dashed border-[#E3E8E7] bg-[#F7F9F8] p-3 text-sm text-[#5F6B6B]">
                                Todavia no hay calculos guardados.
                            </p>
                        </div>
                    </article>
                </aside>
            </div>
        </div>
    </div>
</template>
