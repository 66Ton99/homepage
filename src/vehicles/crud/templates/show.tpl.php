<?= $helper->getHeadPrintCode($entity_class_name) ?>

{% block breadcrumb %}
    <li><a href="{{ path('vehicles_index') }}">{{ 'wiki.name'|trans }}</a></li>
    <li><a href="{{ path('vehicles_admin') }}">{{ 'admin.title'|trans }}</a></li>
    <li><a href="{{ path('<?= $route_name ?>_index') }}"><?= $entity_class_name ?></a></li>
    <li>#{{ <?= $entity_twig_var_singular.'.'.$entity_identifier ?> }}</li>
{% endblock %}

{% block body %}
    <section class="hero">
        <p class="eyebrow">{{ 'admin.title'|trans }}</p>
        <h1><?= $entity_class_name ?> #{{ <?= $entity_twig_var_singular.'.'.$entity_identifier ?> }}</h1>
    </section>

    <article class="panel">
        <div class="table-wrap">
            <table>
                <tbody>
<?php foreach ($entity_fields as $field): ?>
                    <tr>
                        <th scope="row"><?= ucfirst(str_replace('_', ' ', $field['fieldName'])) ?></th>
                        <td class="value">{{ <?= $entity_twig_var_singular.'.'.$field['fieldName'] ?><?php if (in_array($field['type'], ['datetime', 'datetime_immutable', 'date', 'date_immutable'], true)): ?> ? <?= $entity_twig_var_singular.'.'.$field['fieldName'] ?>|format_datetime('medium', 'short') : ''<?php endif ?> }}</td>
                    </tr>
<?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="panel-body">
            <a href="{{ path('<?= $route_name ?>_index') }}">{{ 'admin.back'|trans }}</a>
            <a href="{{ path('<?= $route_name ?>_edit', {'<?= $entity_identifier ?>': <?= $entity_twig_var_singular.'.'.$entity_identifier ?>}) }}">{{ 'admin.edit'|trans }}</a>
        </div>
    </article>
{% endblock %}
