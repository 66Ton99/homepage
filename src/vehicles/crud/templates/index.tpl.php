<?= $helper->getHeadPrintCode($entity_class_name.' index'); ?>

{% block breadcrumb %}
    <li><a href="{{ path('vehicles_index') }}">{{ 'wiki.name'|trans }}</a></li>
    <li><a href="{{ path('vehicles_admin') }}">{{ 'admin.title'|trans }}</a></li>
    <li><?= $entity_class_name ?></li>
{% endblock %}

{% block body %}
    <section class="hero">
        <p class="eyebrow">{{ 'admin.title'|trans }}</p>
        <h1><?= $entity_class_name ?></h1>
    </section>

    <article class="panel">
        <div class="panel-header">
            <div>
                <p class="section-kicker">{{ 'admin.records'|trans }}</p>
                <h2><?= $entity_class_name ?></h2>
            </div>
            <div class="count">{{ 'index.count'|trans({'%count%': <?= $entity_twig_var_plural ?>|length}) }}</div>
        </div>

        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
<?php foreach ($entity_fields as $field): ?>
                        <th scope="col"><?= ucfirst(str_replace('_', ' ', $field['fieldName'])) ?></th>
<?php endforeach; ?>
                        <th scope="col">{{ 'moderation.actions'|trans }}</th>
                    </tr>
                </thead>
                <tbody>
                {% for <?= $entity_twig_var_singular ?> in <?= $entity_twig_var_plural ?> %}
                    <tr>
<?php $first = true; foreach ($entity_fields as $field): ?>
<?php if ($first): $first = false; ?>
                        <th scope="row">{{ <?= $entity_twig_var_singular.'.'.$field['fieldName'] ?><?php if (in_array($field['type'], ['datetime', 'datetime_immutable', 'date', 'date_immutable'], true)): ?> ? <?= $entity_twig_var_singular.'.'.$field['fieldName'] ?>|format_datetime('short', 'short') : ''<?php endif ?> }}</th>
<?php else: ?>
                        <td class="value">{{ <?= $entity_twig_var_singular.'.'.$field['fieldName'] ?><?php if (in_array($field['type'], ['datetime', 'datetime_immutable', 'date', 'date_immutable'], true)): ?> ? <?= $entity_twig_var_singular.'.'.$field['fieldName'] ?>|format_datetime('short', 'short') : ''<?php endif ?> }}</td>
<?php endif ?>
<?php endforeach; ?>
                        <td>
                            <a href="{{ path('<?= $route_name ?>_show', {'<?= $entity_identifier ?>': <?= $entity_twig_var_singular.'.'.$entity_identifier ?>}) }}">{{ 'admin.show'|trans }}</a>
                            <a href="{{ path('<?= $route_name ?>_edit', {'<?= $entity_identifier ?>': <?= $entity_twig_var_singular.'.'.$entity_identifier ?>}) }}">{{ 'admin.edit'|trans }}</a>
                        </td>
                    </tr>
                {% else %}
                    <tr>
                        <td colspan="<?= count($entity_fields) + 1 ?>">{{ 'admin.empty'|trans }}</td>
                    </tr>
                {% endfor %}
                </tbody>
            </table>
        </div>

        <div class="panel-body">
            <a class="oauth-button" href="{{ path('<?= $route_name ?>_new') }}">{{ 'admin.create'|trans }}</a>
        </div>
    </article>
{% endblock %}
