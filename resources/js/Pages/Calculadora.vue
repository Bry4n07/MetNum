<script setup>
import {ref} from 'vue';

const mostrarMensaje = ref(true);
</script>
<template>
    <div class="p-10">
        <button @click="mostrarMensaje = !mostrarMensaje"
        class="bg-blue-500 text-white px-4 py-2 rounded hover:bg-blue-700">
    </button>
    <div v-if="mostrarMensaje" class="mt-4 p-4 bg-green-100 border border-green-400 text-green-700">
        ¡Hola!, Me ves?
    </div>
    <div v-else class="mt-4 p-4 bg-red-100 border border-red-400 text-red-700">
        ¡No hay nada aqui!
    </div>
    </div>
</template>