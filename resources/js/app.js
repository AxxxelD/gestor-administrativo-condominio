import { createApp } from 'vue';
import Aplicacion from './Aplicacion.vue';

const root = document.getElementById('app');
createApp(Aplicacion, { initialName: root.dataset.condominiumName }).mount(root);
