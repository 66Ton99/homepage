/*
 * The wiki's only script bundle.
 *
 * Everything here is an enhancement. Reading, searching, comparing, logging in
 * and editing all work with JavaScript disabled — the server re-checks every
 * constraint and renders its own errors, so a browser that never runs this
 * file loses nothing but the instant feedback.
 */

import './styles/app.css';

// Client-side validation rules, generated from the same Symfony validation
// metadata the server enforces. Never hand-written: adding a constraint to a
// form type or an entity is what changes what the browser checks.
import '../vendor/svaroh/jsformvalidator-bundle/src/Resources/public/js/SvarohJsFormValidator.js';

// The bundle ships a jQuery entry point too. This one is not it: the wiki adds
// no jQuery, so the plain build is what gets loaded and the page ships one
// script and no library.

// The wiki's own constraint, registered on the bundle's namespace so the
// generated rules can name it. Registered after the library's script, because
// the namespace object is created by the library.
import AppValidatorSpecValue from './constraints/SpecValue.js';

window.Svaroh = window.Svaroh || {};
window.Svaroh.constraints = window.Svaroh.constraints || {};
window.Svaroh.constraints.AppValidatorSpecValue = AppValidatorSpecValue;

import './collection.js';
