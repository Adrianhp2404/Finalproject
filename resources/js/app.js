import Alpine from 'alpinejs';
import { brandingPreview } from './modules/branding';
import { bookingFlow, agendaForm, scheduleEditor } from './modules/booking';

window.Alpine = Alpine;

// Componentes registrados ANTES de Alpine.start().
Alpine.data('brandingPreview', brandingPreview);
Alpine.data('bookingFlow', bookingFlow);
Alpine.data('agendaForm', agendaForm);
Alpine.data('scheduleEditor', scheduleEditor);

Alpine.start();
