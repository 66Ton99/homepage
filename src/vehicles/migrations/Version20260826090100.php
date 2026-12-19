<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The attribute registry, seeded as data.
 *
 * The registry is not user content: it fixes the data type, canonical unit,
 * group, display order and measurement convention of every attribute, and the
 * edit form offers nothing outside it. A database without these rows cannot
 * store a specification value at all, so they belong in a migration rather
 * than in fixtures.
 *
 * Frozen on purpose. `App\Spec\AttributeRegistryDefinition` is the living
 * source of truth and `app:registry:sync` carries later additions forward;
 * this file is what the registry looked like at launch and must not be edited
 * to match a later definition.
 *
 * Every attribute here exists because one of the two seed vehicles has a value
 * for it.
 */
final class Version20260826090100 extends AbstractMigration
{
    /** @var list<array{int, string, int}> id, slug, display order */
    private const array GROUPS = [
        [1, 'electric-drive', 10],
        [2, 'engine', 20],
        [3, 'charging', 30],
        [4, 'chassis', 40],
        [5, 'suspension', 50],
        [6, 'dimensions', 60],
    ];

    /**
     * @var list<array{int, int, string, string, string, string|null, string|null, string, int, int, int, float|null, float|null}>
     *      id, group, slug, data type, canonical unit, metric unit, imperial
     *      unit, convention, order, comparable, filterable, min, max
     */
    private const array ATTRIBUTES = [
        [1, 1, 'motor_type', 'string', '', null, null, 'none', 10, 0, 0, null, null],
        [2, 1, 'system_voltage', 'decimal', 'V', null, null, 'none', 20, 1, 1, 0.0, 1000.0],
        [3, 1, 'max_power', 'decimal', 'W', 'kW', 'hp', 'none', 30, 1, 1, 0.0, 500000.0],
        [4, 1, 'rated_power', 'decimal', 'W', 'kW', 'hp', 'none', 40, 1, 0, 0.0, 500000.0],
        [5, 1, 'torque', 'decimal', 'N·m', 'N·m', 'lbf·ft', 'torque_at_motor_shaft', 50, 1, 1, 0.0, 5000.0],
        [6, 1, 'max_motor_speed', 'integer', 'rpm', null, null, 'none', 60, 1, 0, 0.0, 100000.0],
        [7, 1, 'battery_capacity_charge', 'decimal', 'C', 'Ah', 'Ah', 'none', 70, 1, 1, 0.0, 3600000.0],
        [8, 1, 'battery_energy', 'decimal', 'J', 'kWh', 'kWh', 'none', 80, 1, 0, 0.0, 360000000.0],
        [9, 1, 'battery_type', 'string', '', null, null, 'none', 90, 0, 0, null, null],
        [10, 2, 'engine_type', 'string', '', null, null, 'none', 10, 0, 0, null, null],
        [11, 2, 'displacement', 'decimal', 'L', 'cm³', 'cm³', 'none', 20, 1, 1, 0.0, 10.0],
        [12, 2, 'bore', 'decimal', 'm', 'mm', 'in', 'none', 30, 1, 0, 0.0, 0.2],
        [13, 2, 'stroke', 'decimal', 'm', 'mm', 'in', 'none', 40, 1, 0, 0.0, 0.2],
        [14, 3, 'charger_power', 'decimal', 'W', 'kW', 'kW', 'none', 10, 1, 0, 0.0, 400000.0],
        [15, 3, 'charger_line_voltage', 'range', 'V', null, null, 'none', 20, 1, 0, null, null],
        [16, 3, 'charger_line_frequency', 'range', 'Hz', null, null, 'none', 30, 1, 0, null, null],
        [17, 3, 'charger_max_current', 'decimal', 'A', null, null, 'none', 40, 1, 0, 0.0, 400.0],
        [18, 3, 'charging_time_80', 'decimal', 's', 'min', 'min', 'none', 50, 1, 0, 0.0, 360000.0],
        [19, 3, 'charging_time_100', 'decimal', 's', 'min', 'min', 'none', 60, 1, 0, 0.0, 360000.0],
        [20, 3, 'charging_time_at_120v', 'decimal', 's', 'h', 'h', 'none', 70, 1, 0, 0.0, 360000.0],
        [21, 3, 'charging_time_at_240v', 'decimal', 's', 'h', 'h', 'none', 80, 1, 0, 0.0, 360000.0],
        [22, 4, 'frame_design', 'string', '', null, null, 'none', 10, 0, 0, null, null],
        [23, 4, 'subframe_design', 'string', '', null, null, 'none', 20, 0, 0, null, null],
        [24, 4, 'handlebar', 'string', '', null, null, 'none', 30, 0, 0, null, null],
        [25, 4, 'rake', 'decimal', '°', null, null, 'rake_from_vertical', 40, 1, 0, 0.0, 90.0],
        [26, 4, 'fork_offset', 'decimal', 'm', 'mm', 'in', 'none', 50, 1, 0, 0.0, 0.1],
        [27, 4, 'front_brake', 'string', '', null, null, 'none', 60, 0, 0, null, null],
        [28, 4, 'rear_brake', 'string', '', null, null, 'none', 70, 0, 0, null, null],
        [29, 4, 'front_brake_disc_diameter', 'decimal', 'm', 'mm', 'in', 'none', 80, 1, 0, 0.0, 0.5],
        [30, 4, 'rear_brake_disc_diameter', 'decimal', 'm', 'mm', 'in', 'none', 90, 1, 0, 0.0, 0.5],
        [31, 4, 'wheels', 'string', '', null, null, 'none', 100, 0, 0, null, null],
        [32, 4, 'front_tyre', 'string', '', null, null, 'none', 110, 0, 0, null, null],
        [33, 4, 'rear_tyre', 'string', '', null, null, 'none', 120, 0, 0, null, null],
        [34, 4, 'front_tyre_width', 'integer', '', null, null, 'none', 130, 1, 0, 0.0, 400.0],
        [35, 4, 'front_tyre_aspect', 'integer', '', null, null, 'none', 140, 1, 0, 0.0, 200.0],
        [36, 4, 'rear_tyre_width', 'integer', '', null, null, 'none', 150, 1, 0, 0.0, 400.0],
        [37, 4, 'rear_tyre_aspect', 'integer', '', null, null, 'none', 160, 1, 0, 0.0, 200.0],
        [38, 4, 'chain', 'string', '', null, null, 'none', 170, 0, 0, null, null],
        [39, 4, 'secondary_gear_ratio', 'ratio', '', null, null, 'none', 180, 1, 0, null, null],
        [40, 4, 'homologation', 'string', '', null, null, 'none', 190, 0, 0, null, null],
        [41, 5, 'front_suspension', 'string', '', null, null, 'none', 10, 0, 0, null, null],
        [42, 5, 'rear_suspension', 'string', '', null, null, 'none', 20, 0, 0, null, null],
        [43, 5, 'front_suspension_travel', 'decimal', 'm', 'mm', 'in', 'none', 30, 1, 1, 0.0, 1.0],
        [44, 5, 'rear_suspension_travel', 'decimal', 'm', 'mm', 'in', 'none', 40, 1, 1, 0.0, 1.0],
        [45, 6, 'seat_height', 'decimal', 'm', 'mm', 'in', 'unqualified', 10, 1, 1, 0.0, 1.5],
        [46, 6, 'dry_weight', 'decimal', 'kg', 'kg', 'lb', 'weight_dry', 20, 1, 1, 0.0, 1000.0],
        [47, 6, 'wheelbase', 'decimal', 'm', 'mm', 'in', 'none', 30, 1, 1, 0.0, 3.0],
        [48, 6, 'ground_clearance', 'decimal', 'm', 'mm', 'in', 'unqualified', 40, 1, 0, 0.0, 1.0],
    ];

    /** @var list<array{int, string, string, string|null, string|null}> attribute, locale, label, unit label, description */
    private const array TRANSLATIONS = [
        [1, 'en', 'Motor', null, null],
        [1, 'uk', 'Двигун', null, null],
        [2, 'en', 'System voltage', 'V', null],
        [2, 'uk', 'Напруга системи', 'В', null],
        [3, 'en', 'Maximum power', 'kW', null],
        [3, 'uk', 'Максимальна потужність', 'кВт', null],
        [4, 'en', 'Rated output', 'kW', 'Continuous output, as opposed to the peak the motor will hold briefly.'],
        [4, 'uk', 'Номінальна потужність', 'кВт', 'Тривала потужність, на відміну від пікової, яку двигун витримує коротко.'],
        [5, 'en', 'Torque', 'N·m', 'Quoted at the motor shaft unless the value says otherwise. A figure measured at the rear wheel is a different quantity and is annotated as such.'],
        [5, 'uk', 'Крутний момент', 'Н·м', 'Наводиться на валу двигуна, якщо у значенні не зазначено інше. Момент на задньому колесі — це інша величина, і вона позначається окремо.'],
        [6, 'en', 'Maximum motor speed', 'rpm', null],
        [6, 'uk', 'Максимальні оберти двигуна', 'об/хв', null],
        [7, 'en', 'Battery capacity', 'Ah', null],
        [7, 'uk', 'Ємність батареї', 'А·год', null],
        [8, 'en', 'Battery energy', 'kWh', null],
        [8, 'uk', 'Енергія батареї', 'кВт·год', null],
        [9, 'en', 'Traction battery', null, null],
        [9, 'uk', 'Тягова батарея', null, null],
        [10, 'en', 'Engine', null, null],
        [10, 'uk', 'Двигун внутрішнього згоряння', null, null],
        [11, 'en', 'Displacement', 'cm³', null],
        [11, 'uk', 'Робочий об\'єм', 'см³', null],
        [12, 'en', 'Bore', 'mm', null],
        [12, 'uk', 'Діаметр циліндра', 'мм', null],
        [13, 'en', 'Stroke', 'mm', null],
        [13, 'uk', 'Хід поршня', 'мм', null],
        [14, 'en', 'Charging power', 'kW', null],
        [14, 'uk', 'Потужність заряджання', 'кВт', null],
        [15, 'en', 'Charger line voltage', 'V', null],
        [15, 'uk', 'Напруга мережі заряджання', 'В', null],
        [16, 'en', 'Charger line frequency', 'Hz', null],
        [16, 'uk', 'Частота мережі заряджання', 'Гц', null],
        [17, 'en', 'Charger maximum current', 'A', null],
        [17, 'uk', 'Максимальний струм заряджання', 'А', null],
        [18, 'en', 'Charging time to 80 %', 'min', null],
        [18, 'uk', 'Час заряджання до 80 %', 'хв', null],
        [19, 'en', 'Charging time to 100 %', 'min', null],
        [19, 'uk', 'Час заряджання до 100 %', 'хв', null],
        [20, 'en', 'Charging time at 120 V', 'h', null],
        [20, 'uk', 'Час заряджання від 120 В', 'год', null],
        [21, 'en', 'Charging time at 240 V', 'h', null],
        [21, 'uk', 'Час заряджання від 240 В', 'год', null],
        [22, 'en', 'Frame', null, null],
        [22, 'uk', 'Рама', null, null],
        [23, 'en', 'Rear subframe', null, null],
        [23, 'uk', 'Задній підрамник', null, null],
        [24, 'en', 'Handlebar', null, null],
        [24, 'uk', 'Кермо', null, null],
        [25, 'en', 'Rake', '°', 'Measured from vertical. A steering head angle measured from horizontal is converted on the way in; the source figure is kept in the citation.'],
        [25, 'uk', 'Кут нахилу вилки', '°', 'Вимірюється від вертикалі. Кут рульової колонки від горизонталі перераховується під час запису; вихідне число лишається в посиланні на джерело.'],
        [26, 'en', 'Fork offset', 'mm', null],
        [26, 'uk', 'Виліт вилки', 'мм', null],
        [27, 'en', 'Front brake', null, null],
        [27, 'uk', 'Передні гальма', null, null],
        [28, 'en', 'Rear brake', null, null],
        [28, 'uk', 'Задні гальма', null, null],
        [29, 'en', 'Front brake disc diameter', 'mm', null],
        [29, 'uk', 'Діаметр переднього гальмівного диска', 'мм', null],
        [30, 'en', 'Rear brake disc diameter', 'mm', null],
        [30, 'uk', 'Діаметр заднього гальмівного диска', 'мм', null],
        [31, 'en', 'Wheels', null, null],
        [31, 'uk', 'Колеса', null, null],
        [32, 'en', 'Front tyre', null, null],
        [32, 'uk', 'Передня шина', null, null],
        [33, 'en', 'Rear tyre', null, null],
        [33, 'uk', 'Задня шина', null, null],
        [34, 'en', 'Front tyre width', 'mm', null],
        [34, 'uk', 'Ширина передньої шини', 'мм', null],
        [35, 'en', 'Front tyre aspect ratio', '%', null],
        [35, 'uk', 'Профіль передньої шини', '%', null],
        [36, 'en', 'Rear tyre width', 'mm', null],
        [36, 'uk', 'Ширина задньої шини', 'мм', null],
        [37, 'en', 'Rear tyre aspect ratio', '%', null],
        [37, 'uk', 'Профіль задньої шини', '%', null],
        [38, 'en', 'Chain', null, null],
        [38, 'uk', 'Ланцюг', null, null],
        [39, 'en', 'Secondary gear ratio', null, null],
        [39, 'uk', 'Передавальне число головної передачі', null, null],
        [40, 'en', 'Homologation', null, null],
        [40, 'uk', 'Омологація', null, null],
        [41, 'en', 'Front suspension', null, null],
        [41, 'uk', 'Передня підвіска', null, null],
        [42, 'en', 'Rear suspension', null, null],
        [42, 'uk', 'Задня підвіска', null, null],
        [43, 'en', 'Front suspension travel', 'mm', null],
        [43, 'uk', 'Хід передньої підвіски', 'мм', null],
        [44, 'en', 'Rear suspension travel', 'mm', null],
        [44, 'uk', 'Хід задньої підвіски', 'мм', null],
        [45, 'en', 'Seat height', 'mm', 'Manufacturers measure this under different conditions. A value states its own — fully extended, or at static sag — and values under different conditions are never averaged into one number.'],
        [45, 'uk', 'Висота сидіння', 'мм', 'Виробники вимірюють її за різних умов. Кожне значення вказує свою — повністю розвантажена підвіска або статичний прогин, — і значення за різних умов ніколи не усереднюються.'],
        [46, 'en', 'Dry weight', 'kg', 'Without fuel or, on a battery-electric machine, as the manufacturer states it. A source label mentioning fuel on an electric bike is a template artifact and is mapped here.'],
        [46, 'uk', 'Суха вага', 'кг', 'Без палива або — для електричної машини — так, як зазначає виробник. Згадка палива в підписі джерела для електромотоцикла є артефактом шаблону і зводиться сюди.'],
        [47, 'en', 'Wheelbase', 'mm', null],
        [47, 'uk', 'Колісна база', 'мм', null],
        [48, 'en', 'Ground clearance', 'mm', null],
        [48, 'uk', 'Дорожній просвіт', 'мм', null],
    ];

    public function getDescription(): string
    {
        return 'Seed the specification attribute registry';
    }

    public function up(Schema $schema): void
    {
        foreach (self::GROUPS as $group) {
            $this->addSql('INSERT INTO spec_group (id, slug, ord) VALUES (?, ?, ?)', $group);
        }

        foreach (self::ATTRIBUTES as $attribute) {
            $this->addSql(
                'INSERT INTO spec_attribute (id, group_id, slug, data_type, canonical_unit, metric_unit,'
                .' imperial_unit, convention, ord, comparable, filterable, min_canonical, max_canonical)'
                .' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                $attribute,
            );
        }

        foreach (self::TRANSLATIONS as $translation) {
            $this->addSql(
                'INSERT INTO spec_attribute_translation (attribute_id, locale, label, unit_label, description)'
                .' VALUES (?, ?, ?, ?, ?)',
                $translation,
            );
        }
    }

    public function down(Schema $schema): void
    {
        // Values reference these rows, so emptying the registry is only safe
        // on a database that has none — which is the only state this migration
        // is ever rolled back from.
        $this->addSql('DELETE FROM spec_attribute_translation');
        $this->addSql('DELETE FROM spec_attribute');
        $this->addSql('DELETE FROM spec_group');
    }
}
