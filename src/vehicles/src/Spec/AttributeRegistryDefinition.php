<?php

declare(strict_types=1);

namespace App\Spec;

use App\Enum\DataType as T;
use App\Enum\MeasurementConvention as C;

/**
 * The attribute registry, as data.
 *
 * One source of truth for three consumers: the migration that seeds a fresh
 * database, the `app:registry:sync` command that brings a live one forward,
 * and the fixtures the test suite loads. Adding an attribute means editing
 * this file and shipping a migration; it never means an editor typing a new
 * name into a form.
 *
 * Every attribute here exists because one of the two seed vehicles has a value
 * for it. Nothing is speculative.
 *
 * @phpstan-type AttributeDefinition array{
 *     slug: string,
 *     type: T,
 *     unit?: string,
 *     metric?: string,
 *     imperial?: string,
 *     convention?: C,
 *     comparable?: bool,
 *     filterable?: bool,
 *     min?: float,
 *     max?: float,
 *     en: string,
 *     uk: string,
 *     en_unit?: string,
 *     uk_unit?: string,
 *     en_desc?: string,
 *     uk_desc?: string,
 * }
 */
final class AttributeRegistryDefinition
{
    /**
     * Groups in display order.
     *
     * @return array<string, int> slug => ord
     */
    public static function groups(): array
    {
        return [
            'electric-drive' => 10,
            'engine' => 20,
            'charging' => 30,
            'chassis' => 40,
            'suspension' => 50,
            'dimensions' => 60,
        ];
    }

    /**
     * @return array<string, list<AttributeDefinition>> group slug => attributes,
     *                                                  in display order
     */
    public static function attributes(): array
    {
        return [
            'electric-drive' => [
                [
                    'slug' => 'motor_type', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Motor', 'uk' => 'Двигун',
                ],
                [
                    'slug' => 'system_voltage', 'type' => T::Decimal, 'unit' => 'V',
                    'filterable' => true, 'min' => 0.0, 'max' => 1000.0,
                    'en' => 'System voltage', 'uk' => 'Напруга системи',
                    'en_unit' => 'V', 'uk_unit' => 'В',
                ],
                [
                    'slug' => 'max_power', 'type' => T::Decimal, 'unit' => 'W',
                    'metric' => 'kW', 'imperial' => 'hp', 'filterable' => true,
                    'min' => 0.0, 'max' => 500_000.0,
                    'en' => 'Maximum power', 'uk' => 'Максимальна потужність',
                    'en_unit' => 'kW', 'uk_unit' => 'кВт',
                ],
                [
                    'slug' => 'rated_power', 'type' => T::Decimal, 'unit' => 'W',
                    'metric' => 'kW', 'imperial' => 'hp', 'min' => 0.0, 'max' => 500_000.0,
                    'en' => 'Rated output', 'uk' => 'Номінальна потужність',
                    'en_unit' => 'kW', 'uk_unit' => 'кВт',
                    'en_desc' => 'Continuous output, as opposed to the peak the motor will hold briefly.',
                    'uk_desc' => 'Тривала потужність, на відміну від пікової, яку двигун витримує коротко.',
                ],
                [
                    'slug' => 'torque', 'type' => T::Decimal, 'unit' => 'N·m',
                    'metric' => 'N·m', 'imperial' => 'lbf·ft',
                    'convention' => C::TorqueAtMotorShaft, 'filterable' => true,
                    'min' => 0.0, 'max' => 5000.0,
                    'en' => 'Torque', 'uk' => 'Крутний момент',
                    'en_unit' => 'N·m', 'uk_unit' => 'Н·м',
                    'en_desc' => 'Quoted at the motor shaft unless the value says otherwise. A figure measured at the rear wheel is a different quantity and is annotated as such.',
                    'uk_desc' => 'Наводиться на валу двигуна, якщо у значенні не зазначено інше. Момент на задньому колесі — це інша величина, і вона позначається окремо.',
                ],
                [
                    'slug' => 'max_motor_speed', 'type' => T::Integer, 'unit' => 'rpm',
                    'min' => 0.0, 'max' => 100_000.0,
                    'en' => 'Maximum motor speed', 'uk' => 'Максимальні оберти двигуна',
                    'en_unit' => 'rpm', 'uk_unit' => 'об/хв',
                ],
                [
                    'slug' => 'battery_capacity_charge', 'type' => T::Decimal, 'unit' => 'C',
                    'metric' => 'Ah', 'imperial' => 'Ah', 'filterable' => true,
                    'min' => 0.0, 'max' => 3_600_000.0,
                    'en' => 'Battery capacity', 'uk' => 'Ємність батареї',
                    'en_unit' => 'Ah', 'uk_unit' => 'А·год',
                ],
                [
                    'slug' => 'battery_energy', 'type' => T::Decimal, 'unit' => 'J',
                    'metric' => 'kWh', 'imperial' => 'kWh', 'min' => 0.0, 'max' => 360_000_000.0,
                    'en' => 'Battery energy', 'uk' => 'Енергія батареї',
                    'en_unit' => 'kWh', 'uk_unit' => 'кВт·год',
                ],
                [
                    'slug' => 'battery_type', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Traction battery', 'uk' => 'Тягова батарея',
                ],
            ],

            'engine' => [
                [
                    'slug' => 'engine_type', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Engine', 'uk' => 'Двигун внутрішнього згоряння',
                ],
                [
                    'slug' => 'displacement', 'type' => T::Decimal, 'unit' => 'L',
                    'metric' => 'cm³', 'imperial' => 'cm³', 'filterable' => true,
                    'min' => 0.0, 'max' => 10.0,
                    'en' => 'Displacement', 'uk' => "Робочий об'єм",
                    'en_unit' => 'cm³', 'uk_unit' => 'см³',
                ],
                [
                    'slug' => 'bore', 'type' => T::Decimal, 'unit' => 'm',
                    'metric' => 'mm', 'imperial' => 'in', 'min' => 0.0, 'max' => 0.2,
                    'en' => 'Bore', 'uk' => 'Діаметр циліндра',
                    'en_unit' => 'mm', 'uk_unit' => 'мм',
                ],
                [
                    'slug' => 'stroke', 'type' => T::Decimal, 'unit' => 'm',
                    'metric' => 'mm', 'imperial' => 'in', 'min' => 0.0, 'max' => 0.2,
                    'en' => 'Stroke', 'uk' => 'Хід поршня',
                    'en_unit' => 'mm', 'uk_unit' => 'мм',
                ],
            ],

            'charging' => [
                [
                    'slug' => 'charger_power', 'type' => T::Decimal, 'unit' => 'W',
                    'metric' => 'kW', 'imperial' => 'kW', 'min' => 0.0, 'max' => 400_000.0,
                    'en' => 'Charging power', 'uk' => 'Потужність заряджання',
                    'en_unit' => 'kW', 'uk_unit' => 'кВт',
                ],
                [
                    'slug' => 'charger_line_voltage', 'type' => T::Range, 'unit' => 'V',
                    'en' => 'Charger line voltage', 'uk' => 'Напруга мережі заряджання',
                    'en_unit' => 'V', 'uk_unit' => 'В',
                ],
                [
                    'slug' => 'charger_line_frequency', 'type' => T::Range, 'unit' => 'Hz',
                    'en' => 'Charger line frequency', 'uk' => 'Частота мережі заряджання',
                    'en_unit' => 'Hz', 'uk_unit' => 'Гц',
                ],
                [
                    'slug' => 'charger_max_current', 'type' => T::Decimal, 'unit' => 'A',
                    'min' => 0.0, 'max' => 400.0,
                    'en' => 'Charger maximum current', 'uk' => 'Максимальний струм заряджання',
                    'en_unit' => 'A', 'uk_unit' => 'А',
                ],
                [
                    'slug' => 'charging_time_80', 'type' => T::Decimal, 'unit' => 's',
                    'metric' => 'min', 'imperial' => 'min', 'min' => 0.0, 'max' => 360_000.0,
                    'en' => 'Charging time to 80 %', 'uk' => 'Час заряджання до 80 %',
                    'en_unit' => 'min', 'uk_unit' => 'хв',
                ],
                [
                    'slug' => 'charging_time_100', 'type' => T::Decimal, 'unit' => 's',
                    'metric' => 'min', 'imperial' => 'min', 'min' => 0.0, 'max' => 360_000.0,
                    'en' => 'Charging time to 100 %', 'uk' => 'Час заряджання до 100 %',
                    'en_unit' => 'min', 'uk_unit' => 'хв',
                ],
                [
                    'slug' => 'charging_time_at_120v', 'type' => T::Decimal, 'unit' => 's',
                    'metric' => 'h', 'imperial' => 'h', 'min' => 0.0, 'max' => 360_000.0,
                    'en' => 'Charging time at 120 V', 'uk' => 'Час заряджання від 120 В',
                    'en_unit' => 'h', 'uk_unit' => 'год',
                ],
                [
                    'slug' => 'charging_time_at_240v', 'type' => T::Decimal, 'unit' => 's',
                    'metric' => 'h', 'imperial' => 'h', 'min' => 0.0, 'max' => 360_000.0,
                    'en' => 'Charging time at 240 V', 'uk' => 'Час заряджання від 240 В',
                    'en_unit' => 'h', 'uk_unit' => 'год',
                ],
            ],

            'chassis' => [
                [
                    'slug' => 'frame_design', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Frame', 'uk' => 'Рама',
                ],
                [
                    'slug' => 'subframe_design', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Rear subframe', 'uk' => 'Задній підрамник',
                ],
                [
                    'slug' => 'handlebar', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Handlebar', 'uk' => 'Кермо',
                ],
                [
                    'slug' => 'rake', 'type' => T::Decimal, 'unit' => '°',
                    'convention' => C::RakeFromVertical, 'min' => 0.0, 'max' => 90.0,
                    'en' => 'Rake', 'uk' => 'Кут нахилу вилки',
                    'en_unit' => '°', 'uk_unit' => '°',
                    'en_desc' => 'Measured from vertical. A steering head angle measured from horizontal is converted on the way in; the source figure is kept in the citation.',
                    'uk_desc' => 'Вимірюється від вертикалі. Кут рульової колонки від горизонталі перераховується під час запису; вихідне число лишається в посиланні на джерело.',
                ],
                [
                    'slug' => 'fork_offset', 'type' => T::Decimal, 'unit' => 'm',
                    'metric' => 'mm', 'imperial' => 'in', 'min' => 0.0, 'max' => 0.1,
                    'en' => 'Fork offset', 'uk' => 'Виліт вилки',
                    'en_unit' => 'mm', 'uk_unit' => 'мм',
                ],
                [
                    'slug' => 'front_brake', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Front brake', 'uk' => 'Передні гальма',
                ],
                [
                    'slug' => 'rear_brake', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Rear brake', 'uk' => 'Задні гальма',
                ],
                [
                    'slug' => 'front_brake_disc_diameter', 'type' => T::Decimal, 'unit' => 'm',
                    'metric' => 'mm', 'imperial' => 'in', 'min' => 0.0, 'max' => 0.5,
                    'en' => 'Front brake disc diameter', 'uk' => 'Діаметр переднього гальмівного диска',
                    'en_unit' => 'mm', 'uk_unit' => 'мм',
                ],
                [
                    'slug' => 'rear_brake_disc_diameter', 'type' => T::Decimal, 'unit' => 'm',
                    'metric' => 'mm', 'imperial' => 'in', 'min' => 0.0, 'max' => 0.5,
                    'en' => 'Rear brake disc diameter', 'uk' => 'Діаметр заднього гальмівного диска',
                    'en_unit' => 'mm', 'uk_unit' => 'мм',
                ],
                [
                    'slug' => 'wheels', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Wheels', 'uk' => 'Колеса',
                ],
                [
                    'slug' => 'front_tyre', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Front tyre', 'uk' => 'Передня шина',
                ],
                [
                    'slug' => 'rear_tyre', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Rear tyre', 'uk' => 'Задня шина',
                ],
                [
                    'slug' => 'front_tyre_width', 'type' => T::Integer, 'min' => 0.0, 'max' => 400.0,
                    'en' => 'Front tyre width', 'uk' => 'Ширина передньої шини',
                    'en_unit' => 'mm', 'uk_unit' => 'мм',
                ],
                [
                    'slug' => 'front_tyre_aspect', 'type' => T::Integer, 'min' => 0.0, 'max' => 200.0,
                    'en' => 'Front tyre aspect ratio', 'uk' => 'Профіль передньої шини',
                    'en_unit' => '%', 'uk_unit' => '%',
                ],
                [
                    'slug' => 'rear_tyre_width', 'type' => T::Integer, 'min' => 0.0, 'max' => 400.0,
                    'en' => 'Rear tyre width', 'uk' => 'Ширина задньої шини',
                    'en_unit' => 'mm', 'uk_unit' => 'мм',
                ],
                [
                    'slug' => 'rear_tyre_aspect', 'type' => T::Integer, 'min' => 0.0, 'max' => 200.0,
                    'en' => 'Rear tyre aspect ratio', 'uk' => 'Профіль задньої шини',
                    'en_unit' => '%', 'uk_unit' => '%',
                ],
                [
                    'slug' => 'chain', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Chain', 'uk' => 'Ланцюг',
                ],
                [
                    'slug' => 'secondary_gear_ratio', 'type' => T::Ratio,
                    'en' => 'Secondary gear ratio', 'uk' => 'Передавальне число головної передачі',
                ],
                [
                    'slug' => 'homologation', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Homologation', 'uk' => 'Омологація',
                ],
            ],

            'suspension' => [
                [
                    'slug' => 'front_suspension', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Front suspension', 'uk' => 'Передня підвіска',
                ],
                [
                    'slug' => 'rear_suspension', 'type' => T::Text, 'comparable' => false,
                    'en' => 'Rear suspension', 'uk' => 'Задня підвіска',
                ],
                [
                    'slug' => 'front_suspension_travel', 'type' => T::Decimal, 'unit' => 'm',
                    'metric' => 'mm', 'imperial' => 'in', 'filterable' => true,
                    'min' => 0.0, 'max' => 1.0,
                    'en' => 'Front suspension travel', 'uk' => 'Хід передньої підвіски',
                    'en_unit' => 'mm', 'uk_unit' => 'мм',
                ],
                [
                    'slug' => 'rear_suspension_travel', 'type' => T::Decimal, 'unit' => 'm',
                    'metric' => 'mm', 'imperial' => 'in', 'filterable' => true,
                    'min' => 0.0, 'max' => 1.0,
                    'en' => 'Rear suspension travel', 'uk' => 'Хід задньої підвіски',
                    'en_unit' => 'mm', 'uk_unit' => 'мм',
                ],
            ],

            'dimensions' => [
                [
                    'slug' => 'seat_height', 'type' => T::Decimal, 'unit' => 'm',
                    'metric' => 'mm', 'imperial' => 'in',
                    'convention' => C::Unqualified, 'filterable' => true,
                    'min' => 0.0, 'max' => 1.5,
                    'en' => 'Seat height', 'uk' => 'Висота сидіння',
                    'en_unit' => 'mm', 'uk_unit' => 'мм',
                    'en_desc' => 'Manufacturers measure this under different conditions. A value states its own — fully extended, or at static sag — and values under different conditions are never averaged into one number.',
                    'uk_desc' => 'Виробники вимірюють її за різних умов. Кожне значення вказує свою — повністю розвантажена підвіска або статичний прогин, — і значення за різних умов ніколи не усереднюються.',
                ],
                [
                    'slug' => 'dry_weight', 'type' => T::Decimal, 'unit' => 'kg',
                    'metric' => 'kg', 'imperial' => 'lb',
                    'convention' => C::WeightDry, 'filterable' => true,
                    'min' => 0.0, 'max' => 1000.0,
                    'en' => 'Dry weight', 'uk' => 'Суха вага',
                    'en_unit' => 'kg', 'uk_unit' => 'кг',
                    'en_desc' => 'Without fuel or, on a battery-electric machine, as the manufacturer states it. A source label mentioning fuel on an electric bike is a template artifact and is mapped here.',
                    'uk_desc' => 'Без палива або — для електричної машини — так, як зазначає виробник. Згадка палива в підписі джерела для електромотоцикла є артефактом шаблону і зводиться сюди.',
                ],
                [
                    'slug' => 'wheelbase', 'type' => T::Decimal, 'unit' => 'm',
                    'metric' => 'mm', 'imperial' => 'in', 'filterable' => true,
                    'min' => 0.0, 'max' => 3.0,
                    'en' => 'Wheelbase', 'uk' => 'Колісна база',
                    'en_unit' => 'mm', 'uk_unit' => 'мм',
                ],
                [
                    'slug' => 'ground_clearance', 'type' => T::Decimal, 'unit' => 'm',
                    'metric' => 'mm', 'imperial' => 'in',
                    'convention' => C::Unqualified, 'min' => 0.0, 'max' => 1.0,
                    'en' => 'Ground clearance', 'uk' => 'Дорожній просвіт',
                    'en_unit' => 'mm', 'uk_unit' => 'мм',
                ],
            ],
        ];
    }

    /**
     * Flattened, with the group and display order resolved.
     *
     * @return list<array{group: string, ord: int, definition: AttributeDefinition}>
     */
    public static function flattened(): array
    {
        $flat = [];
        foreach (self::attributes() as $group => $definitions) {
            $ord = 0;
            foreach ($definitions as $definition) {
                $flat[] = ['group' => $group, 'ord' => $ord += 10, 'definition' => $definition];
            }
        }

        return $flat;
    }
}
