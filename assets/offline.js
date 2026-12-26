/**
 * The page used without a network (workout_session/offline.html.twig): only what it needs, so that its copy is small.
 */
import './styles/app.css';
import { Application } from '@hotwired/stimulus';
import KeyboardToggleController from './controllers/keyboard_toggle_controller.js';
import OfflinePlayerController from './controllers/offline_player_controller.js';
import OfflineSetsController from './controllers/offline_sets_controller.js';
import StopwatchController from './controllers/stopwatch_controller.js';
import TabBarController from './controllers/tab_bar_controller.js';

const app = Application.start();
app.register('keyboard-toggle', KeyboardToggleController);
app.register('offline-player', OfflinePlayerController);
app.register('offline-sets', OfflineSetsController);
app.register('stopwatch', StopwatchController);
app.register('tab-bar', TabBarController);
