{# Rendered through form_start/form_row, which is what picks up this project's
   form theme — and, through base.html.twig's init_js_validation(), the
   client-side rules svaroh/jsformvalidator-bundle generates from the same
   metadata the server enforces. Nothing here asks for that; it comes for
   free with rendering the Symfony way. #}
{{ form_start(form) }}
    {{ form_errors(form) }}
    {{ form_widget(form) }}
    <button type="submit">{{ button_label|default('edit.save'|trans) }}</button>
{{ form_end(form) }}
