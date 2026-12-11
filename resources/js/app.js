import './bootstrap';
import '@fortawesome/fontawesome-free/css/all.min.css';
import Alpine from 'alpinejs';

if (!document.querySelector('[wire\\:id]')) {
    window.Alpine = Alpine;
    Alpine.start();
}