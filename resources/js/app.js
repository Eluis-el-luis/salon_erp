import Alpine from 'alpinejs';
import dashboard from './dashboard';
import dialogoSistema, { enlazarFormularios } from './dialogo';
import notificationBell from './notification-bell';
import { authorizeAnnulment } from './annulment';

window.Alpine = Alpine;
window.authorizeAnnulment = authorizeAnnulment;

// Componente del Dashboard Gerencial (Centro de Mando SPA)
Alpine.data('dashboard', dashboard);

// Diálogo único del sistema: avisos, confirmaciones, motivos y PIN de supervisor.
// Expone window.Dialogo (aviso, confirmar, motivo, pin) y los formularios con data-dialogo-*.
Alpine.data('dialogoSistema', dialogoSistema);
enlazarFormularios();

// Campanita de Notificaciones en Navbar
Alpine.data('notificationBell', notificationBell);

Alpine.start();
