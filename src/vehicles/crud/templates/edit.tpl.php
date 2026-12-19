<?= $helper->getHeadPrintCode('Edit '.$entity_class_name) ?>

{% block breadcrumb %}
    <li><a href="{{ path('vehicles_index') }}">{{ 'wiki.name'|trans }}</a></li>
    <li><a href="{{ path('vehicles_admin') }}">{{ 'admin.title'|trans }}</a></li>
    <li><a href="{{ path('<?= $route_name ?>_index') }}"><?= $entity_class_name ?></a></li>
    <li>{{ 'admin.edit'|trans }}</li>
{% endblock %}

{% block body %}
    <section class="hero">
        <p class="eyebrow">{{ 'admin.title'|trans }}</p>
        <h1>{{ 'admin.edit'|trans }} — <?= $entity_class_name ?></h1>
    </section>

    <article class="panel form-panel">
        <div class="panel-body">
            {{ include('<?= $templates_path ?>/_form.html.twig', {'button_label': 'edit.save'|trans}) }}
            <p class="note"><a href="{{ path('<?= $route_name ?>_index') }}">{{ 'admin.back'|trans }}</a></p>
        </div>
    </article>

    <article class="panel">
        <div class="panel-header">
            <div>
                <p class="section-kicker">{{ 'admin.danger'|trans }}</p>
                <h2>{{ 'admin.delete'|trans }}</h2>
                <p>{{ 'admin.delete_note'|trans }}</p>
            </div>
        </div>
        <div class="panel-body">
            {{ include('<?= $templates_path ?>/_delete_form.html.twig') }}
        </div>
    </article>
{% endblock %}
