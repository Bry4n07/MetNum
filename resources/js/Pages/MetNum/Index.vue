<script setup>
import axios from 'axios';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import {
    Chart as ChartJS,
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    Title,
    Tooltip,
    Legend,
} from 'chart.js';
import { Line } from 'vue-chartjs';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Title, Tooltip, Legend);

const methodOptionGroups = [
    {
        label: 'Métodos cerrados',
        options: [
            { value: 'bisection', label: 'Biseccion' },
            { value: 'false_position', label: 'Regla Falsa' },
        ],
    },
    {
        label: 'Métodos abiertos',
        options: [
            { value: 'newton', label: 'Newton' },
            { value: 'secant', label: 'Secante' },
            { value: 'multiple_roots', label: 'Raices Multiples' },
            { value: 'muller', label: 'Muller' },
        ],
    },
    {
        label: 'Interpolación',
        options: [
            { value: 'linear_interpolation', label: 'Interpolacion Lineal' },
            { value: 'lagrange_interpolation', label: 'Interpolacion de Lagrange' },
        ],
    },
];

const methodOptions = methodOptionGroups.flatMap((group) => group.options);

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
        note: "f'(x) es opcional: si lo dejas vacío, se aproxima automáticamente.",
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
        note: "f'(x) y f''(x) son opcionales; también busca valores iniciales en -9..9.",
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
};

const availableMethods = new Set(methodOptions.map((option) => option.value));

const createInitialForm = (method = 'bisection') => ({
    method,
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
    f_prime: '',
    f_double_prime: '',
    x0_1: '',
    x0_2: '',
    x0_3: '',
    x0_4: '',
    tolerance: 0.001,
    max_iterations: 100,
});

const form = ref(createInitialForm());

const loading = ref(false);
const errorMessage = ref('');
const result = ref(null);
const history = ref([]);
const historyStorageKey = 'metnum-history-v1';
const showForm = ref(true);
const historyLoadMessage = ref('');
const isHistoryOpen = ref(false);
const isMethodModalOpen = ref(false);
const methodModalButton = ref(null);
const methodModalCloseButton = ref(null);
const createInitialMultipleRootsPanels = () => ({
    scan: false,
    chart: true,
    iterations: true,
});
const multipleRootsPanels = ref(createInitialMultipleRootsPanels());
const multipleRootsRunPanels = ref({});
const showManualInitialValues = ref(false);
const isLoadingFromHistory = ref(false);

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
const usesFunctionField = computed(() => !usesInterpolation.value);
const dashboardGridClass = computed(() => (
    isHistoryOpen.value
        ? 'grid gap-6 lg:grid-cols-[380px_minmax(0,1fr)_340px]'
        : 'grid gap-6 lg:grid-cols-[420px_minmax(0,1fr)]'
));
const isMultipleRootsResult = computed(() => result.value?.method === 'multiple_roots');
const isInterpolationResult = computed(() => ['linear_interpolation', 'lagrange_interpolation'].includes(result.value?.method));
const multipleResults = computed(() => result.value?.results ?? []);
const multipleRootsScanPoints = computed(() => (isMultipleRootsResult.value ? (result.value?.scan_points ?? []) : []));
const multipleRootsExactRoots = computed(() => (isMultipleRootsResult.value ? (result.value?.exact_roots ?? []) : []));
const multipleRootsDetectedPairs = computed(() => (isMultipleRootsResult.value ? (result.value?.detected_pairs ?? []) : []));
const multipleRootsSuggestedInitialValues = computed(() => (isMultipleRootsResult.value ? (result.value?.suggested_initial_values ?? []) : []));
const pairEndpointValues = computed(() => {
    const values = [];
    for (const pair of multipleRootsDetectedPairs.value) {
        if (Number.isFinite(pair?.from)) {
            values.push(pair.from);
        }
        if (Number.isFinite(pair?.to)) {
            values.push(pair.to);
        }
    }

    return values.filter((value, index, array) => array.findIndex((item) => Math.abs(item - value) < 1e-8) === index);
});
const suggestedFromExactRoots = computed(() => (
    multipleRootsSuggestedInitialValues.value.filter((value) => (
        multipleRootsExactRoots.value.some((root) => Math.abs(root - value) < 1e-8)
    ))
));
const suggestedFromSignPairs = computed(() => (
    multipleRootsSuggestedInitialValues.value.filter((value) => (
        pairEndpointValues.value.some((endpoint) => Math.abs(endpoint - value) < 1e-8)
        && !multipleRootsExactRoots.value.some((root) => Math.abs(root - value) < 1e-8)
    ))
));
const suggestedFromOtherSources = computed(() => (
    multipleRootsSuggestedInitialValues.value.filter((value) => (
        !suggestedFromExactRoots.value.some((item) => Math.abs(item - value) < 1e-8)
        && !suggestedFromSignPairs.value.some((item) => Math.abs(item - value) < 1e-8)
    ))
));
const selectedMethodMeta = computed(() => methodMeta[form.value.method] ?? methodMeta.bisection);
const interpolationStep = computed(() => (
    isInterpolationResult.value && Array.isArray(result.value?.iterations) && result.value.iterations.length
        ? result.value.iterations[0]
        : null
));
const lastMullerStep = computed(() => {
    if (result.value?.method !== 'muller') {
        return null;
    }

    const steps = result.value?.steps ?? [];
    return steps.length ? steps[steps.length - 1] : null;
});
const methodDetails = {
    bisection: {
        type: 'Método cerrado',
        idea: 'El método de bisección es una técnica cerrada y robusta para encontrar raíces de una función continua. Parte de un intervalo [a,b] con cambio de signo y lo divide en mitades sucesivas, conservando el subintervalo donde persiste ese cambio de signo. Es muy estable para práctica académica, aunque su convergencia suele ser más lenta que la de métodos abiertos.',
        formula: 'xr = (a + b) / 2',
        needs: 'f(x), a, b, tolerancia, iteraciones máximas',
        stop: 'T = |xr_actual - xr_anterior| <= tolerancia',
        conditions: 'Requiere f(a)*f(b) < 0.',
        example: 'Ejemplo: f(x)=x^3-x-2, a=1, b=2.',
    },
    false_position: {
        type: 'Método cerrado',
        idea: 'La Regla Falsa es un método cerrado que aproxima la raíz usando la intersección de la secante entre (a,f(a)) y (b,f(b)) con el eje x. A diferencia de bisección, no usa el punto medio, sino una estimación lineal que en muchos casos acelera la convergencia. Sigue necesitando un intervalo inicial con cambio de signo.',
        formula: 'xr = (a*f(b) - b*f(a)) / (f(b) - f(a))',
        needs: 'f(x), a, b, tolerancia, iteraciones máximas',
        stop: 'T = |xr_actual - xr_anterior| <= tolerancia',
        conditions: 'Requiere f(a)*f(b) < 0.',
        example: 'Ejemplo: f(x)=x^3-x-2, a=1, b=2.',
    },
    newton: {
        type: 'Método abierto',
        idea: 'Newton-Raphson es un método abierto que aproxima la raíz usando la recta tangente en cada iteración. Desde un valor inicial xi, genera una nueva estimación con la derivada, por lo que puede converger rápidamente si el punto inicial es adecuado. En esta app, la derivada puede ingresarse manualmente o aproximarse numéricamente.',
        formula: "xr = xi - (f(xi) / f'(xi))",
        needs: "f(x), xi, tolerancia, iteraciones máximas; f'(x) es opcional",
        stop: 'T = |xr - xi| <= tolerancia',
        conditions: "f'(xi) no debe ser 0.",
        example: "Ejemplo: f(x)=x^3-6*x^2+11*x-6.1, xi=3.",
    },
    secant: {
        type: 'Método abierto',
        idea: 'El método de la secante es un método abierto que evita derivar explícitamente la función. En cada paso usa dos aproximaciones previas para construir una secante y tomar su intersección con el eje x como nueva estimación. Es una alternativa útil a Newton cuando no se cuenta con derivada analítica.',
        formula: 'xr = xi - (f(xi)*(xi_1 - xi)) / (f(xi_1) - f(xi))',
        needs: 'f(x), xi_1, xi, tolerancia, iteraciones máximas',
        stop: 'T = |xr - xi| <= tolerancia',
        conditions: 'f(xi_1) - f(xi) no debe ser 0.',
        example: 'Ejemplo: f(x)=x^2-4, xi_1=1, xi=3.',
    },
    multiple_roots: {
        type: 'Método abierto',
        idea: 'El método de raíces múltiples es una variante de Newton diseñada para mejorar la aproximación cuando existen raíces con multiplicidad mayor que uno. Usa primera y segunda derivada para corregir el paso iterativo y mejorar estabilidad. En esta app también se sugieren automáticamente valores iniciales con una búsqueda de cambios de signo en -9..9.',
        formula: "xr = xi - (f(xi)*f'(xi)) / ((f'(xi))^2 - f(xi)*f''(xi))",
        needs: "f(x), tolerancia, iteraciones máximas; f'(x) y f''(x) son opcionales",
        stop: 'T = |xr - xi| <= tolerancia',
        conditions: 'El sistema sugiere xi con búsqueda en -9..9.',
        example: "Ejemplo: f(x)=x^3-2*x^2+x, con derivadas correspondientes.",
    },
    muller: {
        type: 'Método abierto',
        idea: 'Müller es un método abierto que construye una parábola con tres puntos para aproximar la raíz de la función. Suele converger bien sin requerir derivadas y puede ser eficiente en funciones no lineales. Debe controlarse el discriminante, ya que puede generar raíces complejas.',
        formula: 'x3 = x2 + (-2*c / denominador)',
        needs: 'f(x), x0, x1, x2, tolerancia, iteraciones máximas',
        stop: 'Err = |x3 - x2| <= tolerancia',
        conditions: 'No admite discriminante negativo en esta versión.',
        example: 'Ejemplo: f(x)=x^3+2*x^2+10*x-20, x0=0, x1=1, x2=2.',
    },
    linear_interpolation: {
        type: 'Interpolación',
        idea: 'La interpolación lineal estima un valor intermedio suponiendo que la relación entre dos puntos conocidos puede aproximarse con una recta. Es un cálculo directo y rápido, ideal cuando se dispone de dos datos de referencia y se necesita una estimación entre ambos.',
        formula: 'y = ((x - x1)/(x2 - x1))*(y2 - y1) + y1',
        needs: 'x, x1, y1, x2, y2',
        stop: 'No aplica: cálculo directo.',
        conditions: 'x1 y x2 no pueden ser iguales.',
        example: 'Ejemplo: x=3.5, x1=3, y1=91, x2=4, y2=135.',
    },
    lagrange_interpolation: {
        type: 'Interpolación',
        idea: 'La interpolación de Lagrange permite aproximar f(x) a partir de puntos conocidos mediante un polinomio interpolante. En este módulo se usa la versión de dos puntos, que es una forma simple y clara para estimar valores intermedios sin necesidad de iterar.',
        formula: 'f(x)=((x-x1)/(x0-x1))*y0 + ((x-x0)/(x1-x0))*y1',
        needs: 'x, x0, y0, x1, y1',
        stop: 'No aplica: cálculo directo.',
        conditions: 'x0 y x1 no pueden ser iguales.',
        example: 'Ejemplo: x=7.5, x0=5, y0=1.519, x1=10, y1=1.307.',
    },
};
const selectedMethodExplanation = computed(() => {
    const method = form.value.method;
    return {
        name: methodMeta[method]?.title ?? 'Método',
        type: methodDetails[method]?.type ?? 'Método numérico',
        idea: methodDetails[method]?.idea ?? '',
        formula: methodDetails[method]?.formula ?? '',
        needs: methodDetails[method]?.needs ?? 'Datos del método seleccionado.',
        stop: methodDetails[method]?.stop ?? 'Depende del método.',
        conditions: methodDetails[method]?.conditions ?? '',
        example: methodDetails[method]?.example ?? '',
    };
});

const tableColumns = computed(() => {
    const map = {
        bisection: [
            { key: 'iteration', label: 'i' },
            { key: 'a', label: 'a' },
            { key: 'b', label: 'b' },
            { key: 'f_a', label: 'f(a)' },
            { key: 'f_b', label: 'f(b)' },
            { key: 'xr', label: 'xr' },
            { key: 'f_xr', label: 'f(xr)' },
            { key: 't', label: 'T' },
        ],
        false_position: [
            { key: 'iteration', label: 'i' },
            { key: 'a', label: 'a' },
            { key: 'b', label: 'b' },
            { key: 'f_a', label: 'f(a)' },
            { key: 'f_b', label: 'f(b)' },
            { key: 'xr', label: 'xr' },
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
    };

    return map[result.value?.method] ?? map.bisection;
});

const multipleRootsChartPoints = computed(() => (isMultipleRootsResult.value ? (result.value?.chart_points ?? []) : []));
const sortedChartPoints = computed(() => {
    const points = [...multipleRootsChartPoints.value]
        .filter((point) => Number.isFinite(point.x) && Number.isFinite(point.y))
        .sort((a, b) => a.x - b.x);

    if (!points.length) {
        return [];
    }

    const deduped = [points[0]];
    for (let i = 1; i < points.length; i++) {
        if (Math.abs(points[i].x - deduped[deduped.length - 1].x) > 1e-10) {
            deduped.push(points[i]);
        }
    }

    return deduped;
});

const rawXBounds = computed(() => {
    const points = sortedChartPoints.value;

    if (!points.length) {
        return { minX: -9, maxX: 9 };
    }

    let minX = points[0].x;
    let maxX = points[0].x;

    for (const point of points) {
        if (point.x < minX) minX = point.x;
        if (point.x > maxX) maxX = point.x;
    }

    return { minX, maxX };
});

const foundRootsOnChart = computed(() => {
    const roots = multipleResults.value
        .map((run) => run.root)
        .filter((root) => typeof root === 'number' && Number.isFinite(root));

    return roots.filter((root, index, array) => array.findIndex((item) => Math.abs(item - root) < 1e-8) === index);
});

const vertexPoint = computed(() => {
    const points = sortedChartPoints.value;
    if (points.length < 3) {
        return null;
    }

    let best = null;
    let bestScore = -Infinity;

    for (let i = 1; i < points.length - 1; i++) {
        const previous = points[i - 1];
        const current = points[i];
        const next = points[i + 1];
        const slopeLeft = current.y - previous.y;
        const slopeRight = next.y - current.y;

        if (slopeLeft === 0 || slopeRight === 0 || (slopeLeft > 0 && slopeRight < 0) || (slopeLeft < 0 && slopeRight > 0)) {
            const score = Math.abs(slopeRight - slopeLeft);
            if (score > bestScore) {
                bestScore = score;
                best = current;
            }
        }
    }

    return best;
});

const keyXValuesForChart = computed(() => {
    const values = [];

    for (const value of foundRootsOnChart.value) {
        values.push(value);
    }

    for (const value of multipleRootsSuggestedInitialValues.value) {
        values.push(value);
    }

    if (vertexPoint.value) {
        values.push(vertexPoint.value.x);
    }

    values.push(0);

    return values.filter((value, index, array) => Number.isFinite(value) && array.findIndex((item) => Math.abs(item - value) < 1e-8) === index);
});

const xDomain = computed(() => {
    const raw = rawXBounds.value;
    const focusPoints = keyXValuesForChart.value;

    let minX = -5;
    let maxX = 5;

    if (focusPoints.length) {
        minX = focusPoints[0];
        maxX = focusPoints[0];

        for (const value of focusPoints) {
            if (value < minX) minX = value;
            if (value > maxX) maxX = value;
        }

        const span = Math.max(maxX - minX, 1);
        const margin = Math.max(0.9, span * 0.35);
        minX -= margin;
        maxX += margin;
    }

    minX = Math.max(minX, raw.minX);
    maxX = Math.min(maxX, raw.maxX);

    if (!Number.isFinite(minX) || !Number.isFinite(maxX) || maxX - minX < 1e-8) {
        return { minX: -5, maxX: 5 };
    }

    return { minX, maxX };
});

const getYFromSortedPoints = (xValue) => {
    const points = sortedChartPoints.value;
    if (!points.length) {
        return null;
    }

    if (xValue <= points[0].x) {
        return points[0].y;
    }

    const lastPoint = points[points.length - 1];
    if (xValue >= lastPoint.x) {
        return lastPoint.y;
    }

    for (let i = 0; i < points.length - 1; i++) {
        const left = points[i];
        const right = points[i + 1];
        if (xValue >= left.x && xValue <= right.x) {
            const ratio = (xValue - left.x) / (right.x - left.x);
            return left.y + ((right.y - left.y) * ratio);
        }
    }

    return null;
};

const sampledCurvePoints = computed(() => {
    const { minX, maxX } = xDomain.value;
    const sampleCount = 200;
    const points = [];
    const step = (maxX - minX) / (sampleCount - 1 || 1);

    for (let i = 0; i < sampleCount; i++) {
        const x = minX + (step * i);
        const y = getYFromSortedPoints(x);
        if (y !== null && Number.isFinite(y)) {
            points.push({ x, y });
        }
    }

    return points;
});

const yInterceptPoint = computed(() => {
    const y = getYFromSortedPoints(0);
    if (y === null || !Number.isFinite(y)) {
        return null;
    }

    return { x: 0, y };
});

const yDomain = computed(() => {
    const points = sampledCurvePoints.value;
    if (!points.length) {
        return { minY: -1, maxY: 1 };
    }

    let minY = points[0].y;
    let maxY = points[0].y;

    for (const point of points) {
        if (point.y < minY) minY = point.y;
        if (point.y > maxY) maxY = point.y;
    }

    minY = Math.min(minY, 0);
    maxY = Math.max(maxY, 0);

    if (minY === maxY) {
        minY -= 1;
        maxY += 1;
    } else {
        const padding = (maxY - minY) * 0.12;
        minY -= padding;
        maxY += padding;
    }

    return { minY, maxY };
});

const formatAxisTick = (value) => {
    if (!Number.isFinite(value)) {
        return value;
    }

    if (Math.abs(value - Math.round(value)) < 1e-8) {
        return String(Math.round(value));
    }

    if (Math.abs(value) >= 100 || Math.abs(value) < 0.01) {
        return Number(value).toExponential(1);
    }

    return value.toFixed(3).replace(/\.?0+$/, '');
};

const suggestedPointsOnChart = computed(() => {
    if (!multipleRootsSuggestedInitialValues.value.length) {
        return [];
    }

    return multipleRootsSuggestedInitialValues.value
        .map((x) => {
            const y = getYFromSortedPoints(x);
            return {
                x,
                y: y ?? 0,
            };
        });
});

const isChartRangeAdjusted = computed(() => {
    return xDomain.value.minX > -9 || xDomain.value.maxX < 9;
});

const rootPointsOnChart = computed(() => {
    if (!foundRootsOnChart.value.length) {
        return [];
    }

    return foundRootsOnChart.value.map((x) => ({
        x,
        y: getYFromSortedPoints(x) ?? 0,
    }));
});

const multipleRootsChartData = computed(() => {
    const datasets = [
        {
            label: 'f(x)',
            type: 'line',
            data: sampledCurvePoints.value,
            borderColor: '#2F6F6D',
            backgroundColor: 'transparent',
            borderWidth: 2,
            tension: 0.25,
            pointRadius: 0,
            pointHoverRadius: 0,
        },
        {
            label: 'Eje X (y=0)',
            type: 'line',
            data: [
                { x: xDomain.value.minX, y: 0 },
                { x: xDomain.value.maxX, y: 0 },
            ],
            borderColor: '#374151',
            borderWidth: 1.2,
            borderDash: [6, 4],
            pointRadius: 0,
            tension: 0,
        },
    ];

    if (rootPointsOnChart.value.length) {
        datasets.push({
            label: 'Raíces encontradas',
            type: 'scatter',
            data: rootPointsOnChart.value,
            backgroundColor: '#C24141',
            borderColor: '#C24141',
            pointRadius: 6,
            pointHoverRadius: 7,
            pointStyle: 'circle',
        });
    }

    if (suggestedPointsOnChart.value.length) {
        datasets.push({
            label: 'xi sugeridos',
            type: 'scatter',
            data: suggestedPointsOnChart.value,
            backgroundColor: '#D97706',
            borderColor: '#D97706',
            pointRadius: 4.5,
            pointHoverRadius: 5.5,
            pointStyle: 'circle',
        });
    }

    return {
        datasets,
    };
});

const multipleRootsChartOptions = computed(() => ({
    responsive: true,
    maintainAspectRatio: false,
    parsing: false,
    animation: false,
    normalized: true,
    interaction: {
        mode: 'nearest',
        intersect: true,
    },
    scales: {
        x: {
            type: 'linear',
            min: xDomain.value.minX,
            max: xDomain.value.maxX,
            title: {
                display: true,
                text: 'x',
                color: '#374151',
                font: {
                    size: 12,
                    weight: '600',
                },
            },
            grid: {
                color: '#E5E7EB',
                lineWidth: 1,
            },
            ticks: {
                color: '#374151',
                maxTicksLimit: 7,
                callback: (value) => formatAxisTick(Number(value)),
            },
        },
        y: {
            min: yDomain.value.minY,
            max: yDomain.value.maxY,
            title: {
                display: true,
                text: 'f(x)',
                color: '#374151',
                font: {
                    size: 12,
                    weight: '600',
                },
            },
            grid: {
                color: '#E5E7EB',
                lineWidth: 1,
            },
            ticks: {
                color: '#374151',
                maxTicksLimit: 7,
                callback: (value) => formatAxisTick(Number(value)),
            },
        },
    },
    plugins: {
        legend: {
            display: true,
            position: 'top',
            labels: {
                color: '#4B5563',
                usePointStyle: true,
                boxWidth: 10,
                boxHeight: 10,
            },
        },
        tooltip: {
            callbacks: {
                title: (items) => (items.length ? items[0].dataset.label : ''),
                label: (context) => {
                    const x = context.parsed?.x;
                    const y = context.parsed?.y;
                    return [`x: ${formatAxisTick(x)}`, `f(x): ${formatAxisTick(y)}`];
                },
            },
        },
    },
}));

const newtonDerivativeSummary = computed(() => (
    result.value?.derivative_source === 'manual'
        ? 'ingresada por el usuario'
        : (result.value?.derivative_source === 'symbolic'
            ? 'calculada automáticamente'
            : 'aproximada numéricamente')
));

const multipleRootsFirstDerivativeSummary = computed(() => (
    result.value?.first_derivative_source === 'manual'
        ? 'ingresada por el usuario'
        : (result.value?.first_derivative_source === 'symbolic'
            ? 'calculada automáticamente'
            : 'aproximada numéricamente')
));

const multipleRootsSecondDerivativeSummary = computed(() => (
    result.value?.second_derivative_source === 'manual'
        ? 'ingresada por el usuario'
        : (result.value?.second_derivative_source === 'symbolic'
            ? 'calculada automáticamente'
            : 'aproximada numéricamente')
));

onMounted(() => {
    try {
        const rawHistory = localStorage.getItem(historyStorageKey);

        if (rawHistory) {
            const parsed = JSON.parse(rawHistory);
            history.value = Array.isArray(parsed) ? parsed : [];
        }
    } catch {
        history.value = [];
    }

    const filteredHistory = history.value.filter((item) => availableMethods.has(item.method));
    if (filteredHistory.length !== history.value.length) {
        history.value = filteredHistory;
        persistHistory();
    }
});

const persistHistory = () => {
    localStorage.setItem(historyStorageKey, JSON.stringify(history.value));
};

const addToHistory = (payload) => {
    history.value.unshift(payload);
    history.value = history.value.slice(0, 15);
    persistHistory();
};

const removeHistoryItem = (index) => {
    history.value.splice(index, 1);
    persistHistory();
};

const resetUiStateForMethodChange = () => {
    result.value = null;
    errorMessage.value = '';
    historyLoadMessage.value = '';
    showForm.value = true;
    showManualInitialValues.value = false;
    multipleRootsPanels.value = createInitialMultipleRootsPanels();
    multipleRootsRunPanels.value = {};
};

const loadHistoryItem = async (item) => {
    if (!availableMethods.has(item.method)) {
        historyLoadMessage.value = 'Este método ya no está disponible.';
        return;
    }

    isLoadingFromHistory.value = true;
    form.value = {
        ...createInitialForm(item.method),
        method: item.method,
        function: item.function ?? '',
        a: item.a ?? '',
        b: item.b ?? '',
        xi: item.xi ?? '',
        xi_1: item.xi_1 ?? '',
        x0: item.x0 ?? '',
        x1: item.x1 ?? '',
        x2: item.x2 ?? '',
        x: item.x ?? '',
        y0: item.y0 ?? '',
        y1: item.y1 ?? '',
        y2: item.y2 ?? '',
        f_prime: item.f_prime ?? '',
        f_double_prime: item.f_double_prime ?? '',
        x0_1: item.x0_1 ?? '',
        x0_2: item.x0_2 ?? '',
        x0_3: item.x0_3 ?? '',
        x0_4: item.x0_4 ?? '',
        tolerance: item.tolerance ?? 0.001,
        max_iterations: item.max_iterations ?? 100,
    };
    await nextTick();
    isLoadingFromHistory.value = false;
    showForm.value = true;
    historyLoadMessage.value = 'Calculo cargado desde historial.';
    if (typeof window !== 'undefined' && window.innerWidth < 1024) {
        isHistoryOpen.value = false;
    }
};

const clearHistory = () => {
    history.value = [];
    localStorage.removeItem(historyStorageKey);
};

const openMethodModal = async () => {
    isMethodModalOpen.value = true;
    await nextTick();
    methodModalCloseButton.value?.focus();
};

const closeMethodModal = () => {
    isMethodModalOpen.value = false;
    nextTick(() => {
        methodModalButton.value?.focus();
    });
};

const onModalEscape = (event) => {
    if (event.key === 'Escape' && isMethodModalOpen.value) {
        closeMethodModal();
    }
};

const toggleMultipleRootsPanel = (panel) => {
    multipleRootsPanels.value[panel] = !multipleRootsPanels.value[panel];
};

const toggleMultipleRootsRunPanel = (index) => {
    multipleRootsRunPanels.value[index] = !(multipleRootsRunPanels.value[index] ?? true);
};

const isMultipleRootsRunPanelOpen = (index) => multipleRootsRunPanels.value[index] ?? true;

const formatNumberSmart = (value) => {
    if (typeof value !== 'number' || !Number.isFinite(value)) {
        return value;
    }

    if (Math.abs(value - Math.round(value)) < 1e-10) {
        return String(Math.round(value));
    }

    return value.toFixed(4).replace(/\.?0+$/, '');
};

const formatDisplayValue = (value) => {
    if (value === null || value === undefined || value === '') {
        return '-';
    }

    if (typeof value === 'number') {
        return formatNumberSmart(value);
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

const linearSubstitutionText = computed(() => {
    const row = interpolationStep.value;
    if (!row || result.value?.method !== 'linear_interpolation') {
        return '';
    }

    return `y = ((${formatDisplayValue(row.x)} - ${formatDisplayValue(row.x1)}) / (${formatDisplayValue(row.x2)} - ${formatDisplayValue(row.x1)})) * (${formatDisplayValue(row.y2)} - ${formatDisplayValue(row.y1)}) + ${formatDisplayValue(row.y1)}`;
});

const lagrangeSubstitutionText = computed(() => {
    const row = interpolationStep.value;
    if (!row || result.value?.method !== 'lagrange_interpolation') {
        return '';
    }

    return `f(${formatDisplayValue(result.value?.x)}) = ((${formatDisplayValue(result.value?.x)} - ${formatDisplayValue(row.x1)}) / (${formatDisplayValue(row.x0)} - ${formatDisplayValue(row.x1)})) * ${formatDisplayValue(row.y0)} + ((${formatDisplayValue(result.value?.x)} - ${formatDisplayValue(row.x0)}) / (${formatDisplayValue(row.x1)} - ${formatDisplayValue(row.x0)})) * ${formatDisplayValue(row.y1)}`;
});

const rightAlignedColumns = new Set([
    'iteration', 'i', 'a', 'b', 'xr', 'f_a', 'f_b', 'f_xr', 't',
    'xi', 'xi_1', 'f_xi_1', 'f_xi', 'f_prime_xi',
    'x0', 'x1', 'x2', 'f_x0', 'f_x1', 'f_x2', 'h0', 'h1', 'd0', 'd1', 'c', 'x3', 'err',
    'x', 'y', 'y0', 'y1', 'y2', 'l0', 'l1', 'f_x',
]);

const isRightAlignedColumn = (key) => rightAlignedColumns.has(key);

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
            const payload = {
                ...withToleranceAndIterations,
                function: form.value.function,
                f_prime: form.value.f_prime,
                f_double_prime: form.value.f_double_prime,
            };
            if (form.value.x0_1 !== '' && form.value.x0_1 !== null && form.value.x0_1 !== undefined) payload.x0_1 = form.value.x0_1;
            if (form.value.x0_2 !== '' && form.value.x0_2 !== null && form.value.x0_2 !== undefined) payload.x0_2 = form.value.x0_2;
            if (form.value.x0_3 !== '' && form.value.x0_3 !== null && form.value.x0_3 !== undefined) payload.x0_3 = form.value.x0_3;
            if (form.value.x0_4 !== '' && form.value.x0_4 !== null && form.value.x0_4 !== undefined) payload.x0_4 = form.value.x0_4;
            return payload;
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
        default:
            return withToleranceAndIterations;
    }
};

const calculate = async () => {
    loading.value = true;
    errorMessage.value = '';
    historyLoadMessage.value = '';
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

watch(
    () => form.value.method,
    (nextMethod) => {
        if (isLoadingFromHistory.value) {
            showForm.value = true;
            return;
        }

        form.value = createInitialForm(nextMethod);
        resetUiStateForMethodChange();
        showForm.value = true;
    }
);

watch(isMethodModalOpen, (isOpen) => {
    document.body.style.overflow = isOpen ? 'hidden' : '';
});

onMounted(() => {
    document.addEventListener('keydown', onModalEscape);
});

onBeforeUnmount(() => {
    document.body.style.overflow = '';
    document.removeEventListener('keydown', onModalEscape);
});

watch(
    () => result.value,
    (nextResult) => {
        if (nextResult?.method !== 'multiple_roots') {
            return;
        }

        const nextState = {};
        (nextResult.results ?? []).forEach((_, index) => {
            nextState[index] = true;
        });
        multipleRootsRunPanels.value = nextState;
    }
);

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
        return 'Búsqueda automática de xi en el rango [-9, 9]';
    }

    if (item.method === 'linear_interpolation') {
        return `x=${formatDisplayValue(item.x)}, x1=${formatDisplayValue(item.x1)}, y1=${formatDisplayValue(item.y1)}, x2=${formatDisplayValue(item.x2)}, y2=${formatDisplayValue(item.y2)}`;
    }

    if (item.method === 'lagrange_interpolation') {
        return `x=${formatDisplayValue(item.x)}, x0=${formatDisplayValue(item.x0)}, y0=${formatDisplayValue(item.y0)}, x1=${formatDisplayValue(item.x1)}, y1=${formatDisplayValue(item.y1)}`;
    }

    return '';
};

const methodLabel = (method) => methodMeta[method]?.title ?? method;
</script>

<template>
    <Head title="MetNum" />
    <div class="min-h-screen bg-[#F7F9F8] text-[#1F2A2A]">
        <div class="mx-auto w-full max-w-[1700px] px-4 py-6 sm:px-6 lg:px-8">
            <section class="overflow-hidden rounded-3xl bg-gradient-to-r from-[#2F6F6D] via-[#4E908D] to-[#7FC8BE] px-6 py-5 text-white shadow-sm sm:px-8 sm:py-6">
                <div>
                    <div class="max-w-6xl">
                        <h1 class="text-[2.35rem] font-medium tracking-[0.01em] sm:text-5xl">MetNum</h1>
                        <p class="mt-2 text-sm leading-relaxed text-white/90 sm:max-w-4xl sm:text-[15px]">Métodos numéricos interactivos para calcular raíces, interpolaciones y revisar iteraciones paso a paso.</p>
                        <div class="mt-3 flex flex-wrap gap-2.5">
                            <span class="rounded-full border border-white/45 bg-white/15 px-3.5 py-1 text-xs font-semibold text-white shadow-sm backdrop-blur-[1px]">Métodos cerrados</span>
                            <span class="rounded-full border border-white/45 bg-white/15 px-3.5 py-1 text-xs font-semibold text-white shadow-sm backdrop-blur-[1px]">Métodos abiertos</span>
                            <span class="rounded-full border border-white/45 bg-white/15 px-3.5 py-1 text-xs font-semibold text-white shadow-sm backdrop-blur-[1px]">Interpolación</span>
                        </div>
                    </div>
                </div>
            </section>

            <div class="mt-6 mb-4 flex justify-end">
                <button type="button" class="rounded-lg border border-[#E3E8E7] bg-[#FFFFFF] px-3 py-2 text-xs font-semibold text-[#2F6F6D]" @click="isHistoryOpen = !isHistoryOpen">
                    {{ isHistoryOpen ? 'Ocultar historial' : 'Mostrar historial' }}
                </button>
            </div>

            <div :class="dashboardGridClass">
                <section class="min-w-0 lg:col-span-2">
                    <div class="grid gap-6 lg:grid-cols-[420px_minmax(0,1fr)]">
                        <aside class="space-y-6">
                            <article class="rounded-2xl border border-[#E3E8E7] bg-[#FFFFFF] p-5 shadow-sm">
                                <div class="flex items-start justify-between gap-3">
                                    <div>
                                        <h2 class="text-lg font-semibold">Configuración</h2>
                                        <p class="text-xs text-[#5F6B6B]">Selecciona un método y completa solo los campos necesarios.</p>
                                    </div>
                                    <button v-if="hasResult && result?.success" type="button" class="rounded-lg border border-[#E3E8E7] px-3 py-1.5 text-xs font-semibold text-[#2F6F6D]" @click="showForm = !showForm">
                                        {{ showForm ? 'Ocultar datos' : 'Mostrar datos' }}
                                    </button>
                                </div>

                                <div class="mt-4 rounded-xl border border-[#E3E8E7] bg-[#F7F9F8] p-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="text-xs font-semibold text-[#2F6F6D]">{{ selectedMethodMeta.title }}</p>
                                        <button ref="methodModalButton" type="button" class="rounded-md border border-[#E3E8E7] bg-white px-2.5 py-1 text-[11px] font-semibold text-[#2F6F6D]" @click="openMethodModal">¿Cómo funciona este método?</button>
                                    </div>
                                    <p class="mt-2 font-mono text-xs">{{ selectedMethodMeta.formula }}</p>
                                    <p class="mt-1 text-[11px] text-[#5F6B6B]">{{ selectedMethodMeta.note }}</p>
                                </div>

                                <form v-if="showForm" class="mt-4 grid gap-3 sm:grid-cols-2" @submit.prevent="calculate">
                                    <label class="sm:col-span-2"><span class="mb-1 block text-sm text-[#5F6B6B]">Método</span><select v-model="form.method" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm"><optgroup v-for="group in methodOptionGroups" :key="group.label" :label="group.label"><option v-for="option in group.options" :key="option.value" :value="option.value">{{ option.label }}</option></optgroup></select></label>
                                    <label v-if="usesFunctionField" class="sm:col-span-2"><span class="mb-1 block text-sm text-[#5F6B6B]">Función f(x)</span><input v-model="form.function" type="text" placeholder="x^3 - x - 2" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesFunctionField" /></label>
                                    <label v-if="usesInterpolation" class="sm:col-span-2"><span class="mb-1 block text-sm text-[#5F6B6B]">x a encontrar</span><input v-model.number="form.x" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesInterpolation" /></label>

                                    <label v-if="usesInterval"><span class="mb-1 block text-sm text-[#5F6B6B]">a</span><input v-model.number="form.a" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesInterval" /></label>
                                    <label v-if="usesInterval"><span class="mb-1 block text-sm text-[#5F6B6B]">b</span><input v-model.number="form.b" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesInterval" /></label>
                                    <label v-if="usesNewton || usesSecant"><span class="mb-1 block text-sm text-[#5F6B6B]">xi</span><input v-model.number="form.xi" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesNewton || usesSecant" /></label>
                                    <label v-if="usesSecant"><span class="mb-1 block text-sm text-[#5F6B6B]">xi_1</span><input v-model.number="form.xi_1" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesSecant" /></label>
                                    <label v-if="usesMuller"><span class="mb-1 block text-sm text-[#5F6B6B]">x0</span><input v-model.number="form.x0" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesMuller" /></label>
                                    <label v-if="usesMuller || usesLinearInterpolation"><span class="mb-1 block text-sm text-[#5F6B6B]">x1</span><input v-model.number="form.x1" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesMuller || usesLinearInterpolation" /></label>
                                    <label v-if="usesMuller || usesLinearInterpolation"><span class="mb-1 block text-sm text-[#5F6B6B]">x2</span><input v-model.number="form.x2" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesMuller || usesLinearInterpolation" /></label>
                                    <label v-if="usesLinearInterpolation"><span class="mb-1 block text-sm text-[#5F6B6B]">y1</span><input v-model.number="form.y1" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesLinearInterpolation" /></label>
                                    <label v-if="usesLinearInterpolation"><span class="mb-1 block text-sm text-[#5F6B6B]">y2</span><input v-model.number="form.y2" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesLinearInterpolation" /></label>
                                    <label v-if="usesLagrangeInterpolation"><span class="mb-1 block text-sm text-[#5F6B6B]">x0</span><input v-model.number="form.x0" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesLagrangeInterpolation" /></label>
                                    <label v-if="usesLagrangeInterpolation"><span class="mb-1 block text-sm text-[#5F6B6B]">x1</span><input v-model.number="form.x1" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesLagrangeInterpolation" /></label>
                                    <label v-if="usesLagrangeInterpolation"><span class="mb-1 block text-sm text-[#5F6B6B]">y0 / f(x0)</span><input v-model.number="form.y0" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesLagrangeInterpolation" /></label>
                                    <label v-if="usesLagrangeInterpolation"><span class="mb-1 block text-sm text-[#5F6B6B]">y1 / f(x1)</span><input v-model.number="form.y1" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" :required="usesLagrangeInterpolation" /></label>
                                    <label v-if="usesNewton || usesMultipleRoots" class="sm:col-span-2">
                                        <span class="mb-1 block text-sm text-[#5F6B6B]">Función derivada f'(x) (opcional)</span>
                                        <input v-model="form.f_prime" type="text" placeholder="3*x^2 - 2" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" />
                                        <span class="mt-1 block text-xs text-[#5F6B6B]">Si lo dejas vacío, MetNum aproximará la derivada automáticamente.</span>
                                    </label>
                                    <label v-if="usesMultipleRoots" class="sm:col-span-2">
                                        <span class="mb-1 block text-sm text-[#5F6B6B]">Función segunda derivada f''(x) (opcional)</span>
                                        <input v-model="form.f_double_prime" type="text" placeholder="6*x" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" />
                                        <span class="mt-1 block text-xs text-[#5F6B6B]">Si la dejas vacía, MetNum aproximará la segunda derivada automáticamente.</span>
                                    </label>
                                    <div v-if="usesMultipleRoots" class="sm:col-span-2 rounded-lg border border-[#E3E8E7] bg-[#F7F9F8] p-3 text-xs text-[#5F6B6B]">El sistema buscará valores iniciales automáticamente evaluando f(x) desde -9 hasta 9.</div>
                                    <div v-if="usesMultipleRoots" class="sm:col-span-2 rounded-lg border border-[#E3E8E7] bg-white p-3">
                                        <button type="button" class="flex w-full items-center justify-between text-left text-sm font-semibold text-[#2F6F6D]" @click="showManualInitialValues = !showManualInitialValues">
                                            <span>Valores iniciales manuales opcionales</span>
                                            <span>{{ showManualInitialValues ? 'Ocultar' : 'Mostrar' }}</span>
                                        </button>
                                        <div v-if="showManualInitialValues" class="mt-3 grid gap-3 sm:grid-cols-2">
                                            <label><span class="mb-1 block text-sm text-[#5F6B6B]">x0_1</span><input v-model.number="form.x0_1" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" /></label>
                                            <label><span class="mb-1 block text-sm text-[#5F6B6B]">x0_2</span><input v-model.number="form.x0_2" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" /></label>
                                            <label><span class="mb-1 block text-sm text-[#5F6B6B]">x0_3</span><input v-model.number="form.x0_3" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" /></label>
                                            <label><span class="mb-1 block text-sm text-[#5F6B6B]">x0_4</span><input v-model.number="form.x0_4" type="number" step="any" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" /></label>
                                        </div>
                                    </div>
                                    <label v-if="!usesInterpolation"><span class="mb-1 block text-sm text-[#5F6B6B]">Tolerancia</span><input v-model.number="form.tolerance" type="number" step="0.000001" min="0.000001" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" /></label>
                                    <label v-if="!usesInterpolation"><span class="mb-1 block text-sm text-[#5F6B6B]">Max iteraciones</span><input v-model.number="form.max_iterations" type="number" min="1" max="1000" class="w-full rounded-lg border border-[#E3E8E7] px-3 py-2 text-sm" /></label>
                                    <div v-if="usesLagrangeInterpolation" class="sm:col-span-2 rounded-lg border border-[#E3E8E7] bg-[#F7F9F8] p-3 text-xs text-[#5F6B6B]">Ejemplo: x=7.5, x0=5, y0=1.519, x1=10, y1=1.307</div>
                                    <div v-if="usesLinearInterpolation" class="sm:col-span-2 rounded-lg border border-[#E3E8E7] bg-[#F7F9F8] p-3 text-xs text-[#5F6B6B]">Ejemplo: x=3.5, x1=3, y1=91, x2=4, y2=135</div>
                                    <div class="sm:col-span-2"><button type="submit" :disabled="loading" class="w-full rounded-lg bg-[#2F6F6D] px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60">{{ loading ? 'Calculando...' : 'Calcular' }}</button></div>
                                </form>
                                <p v-else class="mt-4 rounded-xl border border-dashed border-[#E3E8E7] bg-[#F7F9F8] p-4 text-sm text-[#5F6B6B]">Formulario oculto. Usa “Mostrar datos” para volver a editar.</p>
                            </article>

                            <article class="rounded-2xl border border-[#E3E8E7] bg-white p-4 shadow-sm">
                                <h3 class="text-sm font-semibold">Ayuda de sintaxis</h3>
                                <div class="mt-2 space-y-1.5 text-sm text-[#5F6B6B]">
                                    <p>Multiplicación: <code class="rounded bg-[#F7F9F8] px-1.5 py-0.5 font-mono text-[#1F2A2A]">2*x</code></p>
                                    <p>Potencias: <code class="rounded bg-[#F7F9F8] px-1.5 py-0.5 font-mono text-[#1F2A2A]">x^2</code></p>
                                    <p class="font-medium text-[#C24141]">No uses 2x; escribe 2*x.</p>
                                </div>
                            </article>
                        </aside>

                        <section class="min-w-0 space-y-6">
                            <article v-if="historyLoadMessage" class="rounded-2xl border border-[#4E908D]/30 bg-[#4E908D]/10 p-4 text-sm font-medium text-[#2F6F6D]">{{ historyLoadMessage }}</article>
                            <article v-if="errorMessage" class="rounded-2xl border border-[#C24141]/30 bg-[#C24141]/10 p-4 text-sm font-medium text-[#C24141]">{{ errorMessage }}</article>
                            <article v-if="loading" class="rounded-2xl border border-[#E3E8E7] bg-white p-5 shadow-sm"><p class="text-sm font-medium text-[#2F6F6D]">Procesando método {{ selectedMethodMeta.title }}...</p></article>

                            <article v-else-if="!hasResult" class="rounded-2xl border border-dashed border-[#E3E8E7] bg-white p-10 text-center shadow-sm">
                                <div class="mx-auto mb-4 h-14 w-14 rounded-full border-2 border-dashed border-[#7FC8BE] bg-[#F7F9F8]" />
                                <h3 class="text-base font-semibold">Sin resultados aún</h3>
                                <p class="mt-2 text-sm text-[#5F6B6B]">Completa el formulario y presiona Calcular para generar la tabla.</p>
                            </article>

                            <article v-else class="rounded-2xl border border-[#E3E8E7] bg-white p-5 shadow-sm">
                                <h3 class="text-base font-semibold">Resultado</h3>
                                <div v-if="!isMultipleRootsResult && !isInterpolationResult" class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                                    <p><span class="text-[#5F6B6B]">Método:</span> {{ methodLabel(result.method) }}</p>
                                    <p><span class="text-[#5F6B6B]">Estado:</span> <span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="result.success ? 'bg-[#2E8B57]/10 text-[#2E8B57]' : 'bg-[#D97706]/10 text-[#D97706]'">{{ result.success ? 'Convergente' : 'No convergente' }}</span></p>
                                    <p v-if="result.method === 'muller'" class="sm:col-span-2 text-xl font-semibold text-[#2F6F6D]">x3 final: {{ lastMullerStep?.x3 === undefined ? 'N/A' : formatDisplayValue(lastMullerStep?.x3) }}</p>
                                    <p v-else class="sm:col-span-2 text-xl font-semibold text-[#2F6F6D]">Raíz aproximada: {{ result.root === null ? 'N/A' : formatDisplayValue(result.root) }}</p>
                                    <p v-if="result.method === 'muller'"><span class="text-[#5F6B6B]">x3 final:</span> {{ lastMullerStep?.x3 === undefined ? 'N/A' : formatDisplayValue(lastMullerStep?.x3) }}</p>
                                    <p v-if="result.method === 'muller'"><span class="text-[#5F6B6B]">Err final:</span> {{ lastMullerStep?.err === undefined ? 'N/A' : formatDisplayValue(lastMullerStep?.err) }}</p>
                                    <p v-else><span class="text-[#5F6B6B]">Raíz aproximada:</span> {{ result.root === null ? 'N/A' : formatDisplayValue(result.root) }}</p>
                                    <p><span class="text-[#5F6B6B]">Iteraciones:</span> {{ result.iterations }}</p>
                                    <p><span class="text-[#5F6B6B]">Tolerancia:</span> {{ formatDisplayValue(result.tolerance) }}</p>
                                    <template v-if="result.method === 'newton'">
                                        <p>
                                            <span class="text-[#5F6B6B]">Derivada:</span>
                                            {{ newtonDerivativeSummary }}
                                        </p>
                                        <p v-if="result.derivative_source === 'manual' || result.derivative_source === 'symbolic'">
                                            <span class="text-[#5F6B6B]">f'(x) =</span>
                                            {{ result.derivative_expression || form.f_prime }}
                                        </p>
                                        <p v-if="result.derivative_source === 'numeric'" class="sm:col-span-2 text-xs text-[#5F6B6B]">
                                            No se pudo expresar como fórmula simbólica simple.
                                        </p>
                                        <p v-if="result.derivative_source !== 'manual'">
                                            <span class="text-[#5F6B6B]">f'(xi final) =</span>
                                            {{ result.final_derivative_value === null || result.final_derivative_value === undefined ? '-' : formatDisplayValue(result.final_derivative_value) }}
                                        </p>
                                    </template>
                                    <p v-if="result.success === false && result.message" class="sm:col-span-2"><span class="text-[#5F6B6B]">Mensaje:</span> {{ result.message }}</p>
                                </div>
                                <div v-else-if="isInterpolationResult" class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                                    <p><span class="text-[#5F6B6B]">Método:</span> {{ methodLabel(result.method) }}</p>
                                    <p><span class="text-[#5F6B6B]">Estado:</span> <span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="result.success ? 'bg-[#2E8B57]/10 text-[#2E8B57]' : 'bg-[#D97706]/10 text-[#D97706]'">{{ result.success ? 'Calculado' : 'Sin cálculo' }}</span></p>
                                    <p class="sm:col-span-2 text-xl font-semibold text-[#2F6F6D]">{{ result.method === 'linear_interpolation' ? 'y calculada' : 'f(x)' }}: {{ result.y === null ? 'N/A' : formatDisplayValue(result.y) }}</p>
                                    <p><span class="text-[#5F6B6B]">x:</span> {{ formatDisplayValue(result.x) }}</p>
                                    <p><span class="text-[#5F6B6B]">Valor calculado:</span> {{ result.y === null ? 'N/A' : formatDisplayValue(result.y) }}</p>
                                    <p v-if="result.success === false && result.message" class="sm:col-span-2"><span class="text-[#5F6B6B]">Mensaje:</span> {{ result.message }}</p>
                                </div>
                                <div v-else class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                                    <p><span class="text-[#5F6B6B]">Método:</span> {{ methodLabel(result.method) }}</p>
                                    <p><span class="text-[#5F6B6B]">Estado global:</span> <span class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="result.success ? 'bg-[#2E8B57]/10 text-[#2E8B57]' : 'bg-[#D97706]/10 text-[#D97706]'">{{ result.success ? 'Convergente' : 'Parcial / no convergente' }}</span></p>
                                    <p class="sm:col-span-2 text-xl font-semibold text-[#2F6F6D]">Tablas calculadas: {{ multipleResults.length }}</p>
                                    <p><span class="text-[#5F6B6B]">Tolerancia:</span> {{ formatDisplayValue(result.tolerance) }}</p>
                                    <p><span class="text-[#5F6B6B]">Tablas generadas:</span> {{ multipleResults.length }}</p>
                                    <p>
                                        <span class="text-[#5F6B6B]">Primera derivada:</span>
                                        {{ multipleRootsFirstDerivativeSummary }}
                                    </p>
                                    <p>
                                        <span class="text-[#5F6B6B]">Segunda derivada:</span>
                                        {{ multipleRootsSecondDerivativeSummary }}
                                    </p>
                                    <p v-if="result.first_derivative_source === 'manual' || result.first_derivative_source === 'symbolic'">
                                        <span class="text-[#5F6B6B]">f'(x) =</span>
                                        {{ result.first_derivative_expression || form.f_prime }}
                                    </p>
                                    <p v-if="result.second_derivative_source === 'manual' || result.second_derivative_source === 'symbolic'">
                                        <span class="text-[#5F6B6B]">f''(x) =</span>
                                        {{ result.second_derivative_expression || form.f_double_prime }}
                                    </p>
                                    <p v-if="result.first_derivative_source === 'numeric'" class="sm:col-span-2 text-xs text-[#5F6B6B]">
                                        Primera derivada: no se pudo expresar como fórmula simbólica simple.
                                    </p>
                                    <p v-if="result.second_derivative_source === 'numeric'" class="sm:col-span-2 text-xs text-[#5F6B6B]">
                                        Segunda derivada: no se pudo expresar como fórmula simbólica simple.
                                    </p>
                                </div>
                            </article>

                            <article v-if="isInterpolationResult && result?.success && interpolationStep" class="rounded-2xl border border-[#E3E8E7] bg-white p-5 shadow-sm">
                                <h3 class="mb-3 text-base font-semibold">Desarrollo del cálculo</h3>
                                <div v-if="result.method === 'linear_interpolation'" class="space-y-2 text-sm">
                                    <p><span class="font-semibold text-[#5F6B6B]">Fórmula:</span> <span class="font-mono">y = ((x - x1) / (x2 - x1)) * (y2 - y1) + y1</span></p>
                                    <p><span class="font-semibold text-[#5F6B6B]">Sustitución:</span> <span class="font-mono">{{ linearSubstitutionText }}</span></p>
                                    <p><span class="font-semibold text-[#5F6B6B]">Resultado:</span> <span class="font-mono">y = {{ formatDisplayValue(result.y) }}</span></p>
                                </div>
                                <div v-else-if="result.method === 'lagrange_interpolation'" class="space-y-2 text-sm">
                                    <p><span class="font-semibold text-[#5F6B6B]">Fórmula:</span> <span class="font-mono">f(x) = ((x - x1) / (x0 - x1)) * y0 + ((x - x0) / (x1 - x0)) * y1</span></p>
                                    <p><span class="font-semibold text-[#5F6B6B]">Sustitución:</span> <span class="font-mono">{{ lagrangeSubstitutionText }}</span></p>
                                    <p><span class="font-semibold text-[#5F6B6B]">L0:</span> <span class="font-mono">{{ formatDisplayValue(interpolationStep.l0) }}</span></p>
                                    <p><span class="font-semibold text-[#5F6B6B]">L1:</span> <span class="font-mono">{{ formatDisplayValue(interpolationStep.l1) }}</span></p>
                                    <p><span class="font-semibold text-[#5F6B6B]">Resultado:</span> <span class="font-mono">f({{ formatDisplayValue(result.x) }}) = {{ formatDisplayValue(result.y) }}</span></p>
                                </div>
                            </article>

                            <article v-if="!isMultipleRootsResult && !isInterpolationResult && resultSteps.length" class="rounded-2xl border border-[#E3E8E7] bg-white p-5 shadow-sm">
                                <h3 class="mb-3 text-base font-semibold">Tabla de iteraciones</h3>
                                <div class="overflow-x-auto rounded-lg border border-[#E3E8E7]">
                                    <table class="w-full min-w-max table-auto text-xs sm:text-sm">
                                        <thead class="bg-[#F7F9F8] text-[#5F6B6B]"><tr><th v-for="column in tableColumns" :key="`head-${column.key}`" class="sticky top-0 whitespace-nowrap px-3 py-2 font-semibold" :class="isRightAlignedColumn(column.key) ? 'text-right' : 'text-left'">{{ column.label }}</th></tr></thead>
                                        <tbody><tr v-for="row in resultSteps" :key="`row-${row.iteration ?? row.i ?? row.x}`" class="border-t border-[#E3E8E7]"><td v-for="column in tableColumns" :key="`cell-${column.key}`" class="whitespace-nowrap px-3 py-2 tabular-nums" :class="isRightAlignedColumn(column.key) ? 'text-right' : 'text-left'">{{ formatTableCell(row[column.key], column.key) }}</td></tr></tbody>
                                    </table>
                                </div>
                            </article>

                            <template v-if="isMultipleRootsResult">
                                <article class="rounded-2xl border border-[#E3E8E7] bg-white p-5 shadow-sm">
                                    <h3 class="text-base font-semibold">Búsqueda automática</h3>
                                    <div class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                                        <p><span class="text-[#5F6B6B]">f(x):</span> {{ form.function || '-' }}</p>
                                        <p><span class="text-[#5F6B6B]">Rango de búsqueda:</span> -9 a 9</p>
                                        <p><span class="text-[#5F6B6B]">Primera derivada:</span> {{ multipleRootsFirstDerivativeSummary }}</p>
                                        <p><span class="text-[#5F6B6B]">Segunda derivada:</span> {{ multipleRootsSecondDerivativeSummary }}</p>
                                        <p v-if="result.first_derivative_source === 'manual' || result.first_derivative_source === 'symbolic'"><span class="text-[#5F6B6B]">f'(x) =</span> {{ result.first_derivative_expression || form.f_prime }}</p>
                                        <p v-if="result.second_derivative_source === 'manual' || result.second_derivative_source === 'symbolic'"><span class="text-[#5F6B6B]">f''(x) =</span> {{ result.second_derivative_expression || form.f_double_prime }}</p>
                                        <p v-if="result.first_derivative_source === 'numeric'" class="sm:col-span-2 text-xs text-[#5F6B6B]">Primera derivada aproximada numéricamente (sin fórmula simbólica simple).</p>
                                        <p v-if="result.second_derivative_source === 'numeric'" class="sm:col-span-2 text-xs text-[#5F6B6B]">Segunda derivada aproximada numéricamente (sin fórmula simbólica simple).</p>
                                    </div>

                                    <div v-if="multipleRootsDetectedPairs.length" class="mt-4">
                                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-[#5F6B6B]">Pares con cambio de signo</p>
                                        <div class="flex flex-wrap gap-2">
                                            <span v-for="pair in multipleRootsDetectedPairs" :key="`pair-${pair.from}-${pair.to}`" class="rounded-full border border-[#E3E8E7] bg-[#F7F9F8] px-3 py-1 text-xs font-semibold text-[#2F6F6D]">({{ pair.from }}, {{ pair.to }})</span>
                                        </div>
                                    </div>

                                    <div v-if="multipleRootsExactRoots.length" class="mt-4">
                                        <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-[#5F6B6B]">Raíces exactas encontradas</p>
                                        <div class="flex flex-wrap gap-2">
                                            <span v-for="value in multipleRootsExactRoots" :key="`exact-root-${value}`" class="rounded-full border border-[#E3E8E7] bg-[#F7F9F8] px-3 py-1 text-xs font-semibold text-[#2F6F6D]">{{ formatDisplayValue(value) }}</span>
                                        </div>
                                    </div>

                                    <div v-if="multipleRootsSuggestedInitialValues.length" class="mt-4 space-y-3">
                                        <p class="text-xs font-semibold uppercase tracking-wide text-[#5F6B6B]">xi sugeridos</p>
                                        <div v-if="suggestedFromExactRoots.length" class="space-y-2">
                                            <div class="flex flex-wrap gap-2">
                                                <span v-for="value in suggestedFromExactRoots" :key="`suggested-exact-${value}`" class="rounded-full bg-[#4E908D]/10 px-3 py-1 text-xs font-semibold text-[#2F6F6D]">{{ formatDisplayValue(value) }}</span>
                                            </div>
                                            <p class="text-xs text-[#5F6B6B]">Estos valores se sugieren porque f(x)=0 en la tabla de búsqueda.</p>
                                        </div>
                                        <div v-if="suggestedFromSignPairs.length" class="space-y-2">
                                            <div class="flex flex-wrap gap-2">
                                                <span v-for="value in suggestedFromSignPairs" :key="`suggested-pair-${value}`" class="rounded-full bg-[#D97706]/10 px-3 py-1 text-xs font-semibold text-[#D97706]">{{ formatDisplayValue(value) }}</span>
                                            </div>
                                            <p class="text-xs text-[#5F6B6B]">Estos valores se sugieren a partir de los extremos de los pares con cambio de signo.</p>
                                        </div>
                                        <div v-if="suggestedFromOtherSources.length" class="space-y-2">
                                            <div class="flex flex-wrap gap-2">
                                                <span v-for="value in suggestedFromOtherSources" :key="`suggested-other-${value}`" class="rounded-full border border-[#E3E8E7] bg-[#F7F9F8] px-3 py-1 text-xs font-semibold text-[#2F6F6D]">{{ formatDisplayValue(value) }}</span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mt-4">
                                        <button type="button" class="rounded-lg border border-[#E3E8E7] px-3 py-1.5 text-xs font-semibold text-[#2F6F6D]" @click="toggleMultipleRootsPanel('scan')">
                                            {{ multipleRootsPanels.scan ? 'Ocultar tabla de búsqueda' : 'Mostrar tabla de búsqueda' }}
                                        </button>
                                    </div>
                                    <div v-if="multipleRootsPanels.scan" class="mt-3 w-full overflow-x-auto rounded-lg border border-[#E3E8E7]">
                                        <table class="w-full min-w-max table-auto text-xs sm:text-sm">
                                            <thead class="bg-[#F7F9F8] text-[#5F6B6B]">
                                                <tr>
                                                    <th class="sticky top-0 whitespace-nowrap px-3 py-2 text-right">x</th>
                                                    <th class="sticky top-0 whitespace-nowrap px-3 py-2 text-right">f(x)</th>
                                                    <th class="sticky top-0 whitespace-nowrap px-3 py-2 text-left">Signo</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                <tr v-for="point in multipleRootsScanPoints" :key="`scan-${point.x}`" class="border-t border-[#E3E8E7]">
                                                    <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ point.x }}</td>
                                                    <td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ point.fx === null ? '-' : formatDisplayValue(point.fx) }}</td>
                                                    <td class="whitespace-nowrap px-3 py-2 text-left">{{ point.sign }}</td>
                                                </tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </article>
                                <article v-if="multipleRootsChartPoints.length" class="rounded-2xl border border-[#E3E8E7] bg-white p-5 shadow-sm">
                                    <button type="button" class="mb-3 flex w-full items-center justify-between text-left" @click="toggleMultipleRootsPanel('chart')">
                                        <h3 class="text-base font-semibold">Gráfica</h3>
                                        <span class="text-sm font-semibold text-[#2F6F6D]">{{ multipleRootsPanels.chart ? 'Ocultar' : 'Mostrar' }}</span>
                                    </button>
                                    <p class="mb-2 text-xs text-[#5F6B6B] font-mono">f(x) = {{ form.function || '-' }}</p>
                                    <div v-if="multipleRootsPanels.chart" class="h-[380px] w-full rounded-lg border border-[#E3E8E7] bg-white p-2">
                                        <Line :data="multipleRootsChartData" :options="multipleRootsChartOptions" />
                                    </div>
                                    <p v-if="isChartRangeAdjusted" class="mt-2 text-xs text-[#5F6B6B]">La búsqueda se realiza de -9 a 9; la gráfica se ajusta para mejorar la visualización.</p>
                                </article>
                                <article v-if="multipleResults.length" class="rounded-2xl border border-[#E3E8E7] bg-white p-5 shadow-sm"><button type="button" class="mb-3 flex w-full items-center justify-between text-left" @click="toggleMultipleRootsPanel('iterations')"><h3 class="text-base font-semibold">Tablas por xi</h3><span class="text-sm font-semibold text-[#2F6F6D]">{{ multipleRootsPanels.iterations ? 'Ocultar' : 'Mostrar' }}</span></button><div v-if="multipleRootsPanels.iterations" class="space-y-4"><article v-for="(run, index) in multipleResults" :key="`mr-${index}`" class="rounded-xl border border-[#E3E8E7] bg-[#F7F9F8] p-4"><button type="button" class="flex w-full items-center justify-between text-left" @click="toggleMultipleRootsRunPanel(index)"><div class="flex flex-wrap items-center gap-2 text-sm"><span class="rounded-full bg-white px-3 py-1 text-[#2F6F6D]">xi: {{ formatDisplayValue(run.initial_value) }}</span><span class="rounded-full px-3 py-1" :class="run.success ? 'bg-[#2E8B57]/10 text-[#2E8B57]' : 'bg-[#D97706]/10 text-[#D97706]'">{{ run.success ? 'Convergente' : 'Sin convergencia' }}</span></div><span class="text-sm font-semibold text-[#2F6F6D]">{{ isMultipleRootsRunPanelOpen(index) ? 'Ocultar' : 'Mostrar' }}</span></button><div v-if="isMultipleRootsRunPanelOpen(index)" class="mt-3 w-full overflow-x-auto rounded-lg border border-[#E3E8E7] bg-white"><table class="w-full min-w-max table-auto text-xs sm:text-sm"><thead class="bg-[#F7F9F8] text-[#5F6B6B]"><tr><th class="sticky top-0 whitespace-nowrap px-3 py-2 text-right">i</th><th class="sticky top-0 whitespace-nowrap px-3 py-2 text-right">xi</th><th class="sticky top-0 whitespace-nowrap px-3 py-2 text-right">f(xi)</th><th class="sticky top-0 whitespace-nowrap px-3 py-2 text-right">f'(xi)</th><th class="sticky top-0 whitespace-nowrap px-3 py-2 text-right">f''(xi)</th><th class="sticky top-0 whitespace-nowrap px-3 py-2 text-right">xr</th><th class="sticky top-0 whitespace-nowrap px-3 py-2 text-right">T</th></tr></thead><tbody><tr v-for="row in run.iterations" :key="`mr-row-${index}-${row.iteration}`" class="border-t border-[#E3E8E7]"><td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ row.iteration }}</td><td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ formatDisplayValue(row.xi) }}</td><td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ formatDisplayValue(row.f_xi) }}</td><td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ formatDisplayValue(row.f_prime_xi) }}</td><td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ formatDisplayValue(row.f_double_prime_xi) }}</td><td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ formatDisplayValue(row.xr) }}</td><td class="whitespace-nowrap px-3 py-2 text-right tabular-nums">{{ formatDisplayValue(row.t) }}</td></tr></tbody></table></div></article></div></article>
                            </template>
                        </section>
                    </div>
                </section>

                <aside v-if="isHistoryOpen" class="hidden lg:block">
                    <article class="sticky top-6 rounded-2xl border border-[#E3E8E7] bg-white p-5 shadow-sm">
                        <div class="mb-3 flex items-center justify-between gap-3">
                            <h3 class="text-base font-semibold">Historial</h3>
                            <button type="button" class="rounded-lg border border-[#E3E8E7] px-3 py-1.5 text-xs font-semibold text-[#5F6B6B]" @click="clearHistory">Limpiar historial</button>
                        </div>
                        <div v-if="history.length === 0" class="rounded-xl border border-dashed border-[#E3E8E7] bg-[#F7F9F8] p-4 text-sm text-[#5F6B6B]">Aún no hay cálculos guardados.</div>
                        <div v-else class="max-h-[72vh] space-y-3 overflow-y-auto pr-1">
                            <article v-for="(item, index) in history" :key="`desktop-${item.at}-${index}`" class="rounded-xl border border-[#E3E8E7] bg-[#F7F9F8] p-3">
                                <p class="truncate text-[11px] text-[#5F6B6B]">{{ new Date(item.at).toLocaleString() }}</p>
                                <p class="mt-1 truncate text-sm font-semibold">{{ methodLabel(item.method) }}</p>
                                <p class="mt-1 break-words text-xs text-[#5F6B6B]">{{ item.function || historySummary(item) }}</p>
                                <p class="mt-1 text-xs" :class="item.success ? 'text-[#2E8B57]' : 'text-[#D97706]'">Resultado: {{ item.root === null ? 'N/A' : formatDisplayValue(item.root) }}</p>
                                <div class="mt-2 flex gap-2"><button type="button" class="rounded-md bg-[#2F6F6D] px-2.5 py-1 text-xs font-semibold text-white" @click="loadHistoryItem(item)">Cargar</button><button type="button" class="rounded-md border border-[#E3E8E7] bg-white px-2.5 py-1 text-xs font-semibold text-[#C24141]" @click="removeHistoryItem(index)">Eliminar</button></div>
                            </article>
                        </div>
                    </article>
                </aside>
            </div>

            <article v-if="isHistoryOpen" class="mt-6 rounded-2xl border border-[#E3E8E7] bg-white p-5 shadow-sm lg:hidden">
                <div class="mb-3 flex items-center justify-between gap-3"><h3 class="text-base font-semibold">Historial</h3><button type="button" class="rounded-lg border border-[#E3E8E7] px-3 py-1.5 text-xs font-semibold text-[#5F6B6B]" @click="clearHistory">Limpiar historial</button></div>
                <div v-if="history.length === 0" class="rounded-xl border border-dashed border-[#E3E8E7] bg-[#F7F9F8] p-4 text-sm text-[#5F6B6B]">Aún no hay cálculos guardados.</div>
                <div v-else class="max-h-[24rem] space-y-3 overflow-y-auto pr-1">
                    <article v-for="(item, index) in history" :key="`mobile-${item.at}-${index}`" class="rounded-xl border border-[#E3E8E7] bg-[#F7F9F8] p-3">
                        <p class="truncate text-[11px] text-[#5F6B6B]">{{ new Date(item.at).toLocaleString() }}</p>
                        <p class="mt-1 truncate text-sm font-semibold">{{ methodLabel(item.method) }}</p>
                        <p class="mt-1 break-words text-xs text-[#5F6B6B]">{{ item.function || historySummary(item) }}</p>
                        <p class="mt-1 text-xs" :class="item.success ? 'text-[#2E8B57]' : 'text-[#D97706]'">Resultado: {{ item.root === null ? 'N/A' : formatDisplayValue(item.root) }}</p>
                        <div class="mt-2 flex gap-2"><button type="button" class="rounded-md bg-[#2F6F6D] px-2.5 py-1 text-xs font-semibold text-white" @click="loadHistoryItem(item)">Cargar</button><button type="button" class="rounded-md border border-[#E3E8E7] bg-white px-2.5 py-1 text-xs font-semibold text-[#C24141]" @click="removeHistoryItem(index)">Eliminar</button></div>
                    </article>
                </div>
            </article>
        </div>

        <div v-if="isMethodModalOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-[#1F2A2A]/45 px-4 backdrop-blur-sm" @click.self="closeMethodModal">
            <article class="w-full max-w-2xl rounded-2xl border border-[#E3E8E7] bg-white p-5 shadow-xl sm:p-6">
                <div class="flex items-start justify-between gap-3">
                    <div><p class="text-xs font-semibold uppercase tracking-wide text-[#4E908D]">{{ selectedMethodExplanation.type }}</p><h3 class="mt-1 text-lg font-semibold">{{ selectedMethodExplanation.name }}</h3></div>
                    <button ref="methodModalCloseButton" type="button" class="rounded-lg border border-[#E3E8E7] px-2.5 py-1 text-sm font-semibold text-[#5F6B6B]" @click="closeMethodModal">X</button>
                </div>
                <div class="mt-4 space-y-3 text-sm text-[#5F6B6B]">
                    <p><span class="font-semibold text-[#1F2A2A]">Idea principal:</span> {{ selectedMethodExplanation.idea }}</p>
                    <p><span class="font-semibold text-[#1F2A2A]">Fórmula principal:</span> <span class="font-mono text-[#1F2A2A]">{{ selectedMethodExplanation.formula }}</span></p>
                    <p><span class="font-semibold text-[#1F2A2A]">Datos necesarios:</span> {{ selectedMethodExplanation.needs }}</p>
                    <p><span class="font-semibold text-[#1F2A2A]">Criterio de parada:</span> {{ selectedMethodExplanation.stop }}</p>
                    <p><span class="font-semibold text-[#1F2A2A]">Condiciones importantes:</span> {{ selectedMethodExplanation.conditions }}</p>
                    <p><span class="font-semibold text-[#1F2A2A]">Mini ejemplo:</span> {{ selectedMethodExplanation.example }}</p>
                </div>
            </article>
        </div>
    </div>
</template>

<style scoped>
input[type='number']::-webkit-outer-spin-button,
input[type='number']::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
}

input[type='number'] {
    -moz-appearance: textfield;
    appearance: textfield;
}
</style>
