/**
 * The browser's half of App\Validator\SpecValue.
 *
 * Registered on Svaroh.constraints under the PHP class name with the namespace
 * separators removed, which is how the bundle instantiates it. The rules
 * themselves are not written here — they arrive as the `attributes` option,
 * generated from the same registry the server validates against. What is
 * written here is only the checking, exactly as Symfony's own constraints
 * duplicate theirs.
 *
 * Reading the sibling attribute select at validation time rather than at
 * render time is what makes a row added after page load work: the prototype
 * every new row is cloned from carries this constraint with the whole registry
 * in it, so whichever attribute the reader then picks already has its rule.
 */
export default function AppValidatorSpecValue() {
    this.attributes = {};
    this.attributeField = 'attribute';
    this.invalidMessage = '';
    this.unknownUnitMessage = '';
    this.rangeMessage = '';
    this.requiredMessage = '';

    /**
     * The rule for whichever attribute this row currently names.
     *
     * @param {SvarohJsFormElement} element
     *
     * @return {Object|null}
     */
    this.rule = function (element) {
        var row = this.row(element);
        if (!row) {
            return null;
        }

        var select = row.querySelector('[data-spec-attribute]');
        var slug = select ? select.value : '';

        return Object.prototype.hasOwnProperty.call(this.attributes, slug) ? this.attributes[slug] : null;
    };

    /**
     * The row this constraint is checking.
     *
     * The constraint sits on the row form rather than on the value field, so
     * the element it is handed is compound and may have no DOM node of its
     * own. Its id still addresses the row's fields, which is enough to find
     * the row itself.
     *
     * @param {SvarohJsFormElement} element
     *
     * @return {Element|null}
     */
    this.row = function (element) {
        if (!element) {
            return null;
        }

        var node = element.domNode || null;

        if (!node && element.id) {
            node = document.getElementById(element.id) || document.getElementById(element.id + '_raw');
        }

        return node ? node.closest('[data-spec-row]') : null;
    };

    /** Whether this row says the source published no value. */
    this.isUnknown = function (element) {
        var row = this.row(element);
        var box = row ? row.querySelector('[data-spec-unknown]') : null;

        return !!box && box.checked;
    };

    /** The text the row's value field holds. */
    this.rawValue = function (element, value) {
        if ('string' === typeof value) {
            return value.trim();
        }

        // A form-level constraint is handed the row's whole data rather than
        // one field's, so read the field the message will be reported on.
        var row = this.row(element);
        var input = row ? row.querySelector('[data-spec-value]') : null;

        return input ? String(input.value).trim() : '';
    };

    /**
     * A number as a spec sheet writes it. The KTM sheet prints "50,4 V" and
     * "37.6 NM" on the same page, so neither separator can be assumed.
     *
     * @param {String} text
     *
     * @return {Number}
     */
    this.toNumber = function (text) {
        var s = text.replace(/[\s   ]/g, '');
        var hasComma = s.indexOf(',') !== -1;
        var hasDot = s.indexOf('.') !== -1;

        if (hasComma && hasDot) {
            var decimal = s.lastIndexOf(',') > s.lastIndexOf('.') ? ',' : '.';
            var grouping = decimal === ',' ? '.' : ',';
            s = s.split(grouping).join('').replace(decimal, '.');
        } else if (hasComma) {
            s = /^\d{1,3}(,\d{3})+$/.test(s) ? s.split(',').join('') : s.replace(',', '.');
        } else if (hasDot && /^\d{1,3}(\.\d{3})+$/.test(s)) {
            s = s.split('.').join('');
        }

        return /^[+-]?\d+(\.\d+)?$/.test(s) ? parseFloat(s) : NaN;
    };

    /**
     * Split "910 MM" into its number and its unit. Returns null when the text
     * does not begin with a number at all.
     *
     * @param {String} text
     *
     * @return {Object|null}
     */
    this.split = function (text) {
        var parts = /^\s*([+-]?[\d.,\s]*\d)\s*(.*)$/.exec(text);

        if (null === parts) {
            return null;
        }

        var number = this.toNumber(parts[1]);

        return isNaN(number) ? null : { number: number, unit: parts[2].trim() };
    };

    /**
     * @param {String} text
     * @param {Object} rule
     *
     * @return {Array|null} the canonical numbers this text holds, or null if it
     *                      does not read as the attribute's type
     */
    this.canonicalNumbers = function (text, rule) {
        var self = this;
        var pieces;

        if ('ratio' === rule.dataType) {
            pieces = /^\s*(\d+)\s*[:\/]\s*(\d+)\s*$/.exec(text);

            return null === pieces || 0 === parseInt(pieces[2], 10)
                ? null
                : [parseInt(pieces[1], 10) / parseInt(pieces[2], 10)];
        }

        if ('string' === rule.dataType || 'enum' === rule.dataType || 'boolean' === rule.dataType) {
            return [];
        }

        var factor = function (unit) {
            if ('' === unit) {
                return 1;
            }

            var key = unit.toLowerCase();

            return Object.prototype.hasOwnProperty.call(rule.units, key) ? rule.units[key] : null;
        };

        if ('range' === rule.dataType) {
            pieces = /^\s*([^-–—]+?)\s*(?:-|–|—)\s*(.+?)\s*$/.exec(text);
            if (null === pieces) {
                return null;
            }

            var low = self.split(pieces[1]);
            var high = self.split(pieces[2]);
            if (!low || !high) {
                return null;
            }

            var rangeFactor = factor(high.unit || low.unit);
            if (null === rangeFactor) {
                return 'unit';
            }

            return [low.number * rangeFactor, high.number * rangeFactor];
        }

        var single = self.split(text);
        if (!single) {
            return null;
        }

        if ('integer' === rule.dataType && single.number !== Math.round(single.number)) {
            return null;
        }

        var singleFactor = factor(single.unit);

        return null === singleFactor ? 'unit' : [single.number * singleFactor];
    };

    /**
     * @param {*} value
     * @param {SvarohJsFormElement} element
     *
     * @return {Array}
     */
    this.validate = function (value, element) {
        var errors = [];
        var text = this.rawValue(element, value);

        if (this.isUnknown(element)) {
            // An unknown value holds no number by definition.
            return errors;
        }

        var rule = this.rule(element);
        if (null === rule) {
            // No attribute picked yet — its own constraint reports that.
            return errors;
        }

        if ('' === text) {
            errors.push(this.requiredMessage);

            return errors;
        }

        var numbers = this.canonicalNumbers(text, rule);

        if (null === numbers) {
            errors.push(this.invalidMessage.replace('{{ value }}', text));

            return errors;
        }

        if ('unit' === numbers) {
            errors.push(this.unknownUnitMessage.replace('{{ value }}', text));

            return errors;
        }

        for (var i = 0; i < numbers.length; i++) {
            var canonical = numbers[i];

            if ((null !== rule.min && canonical < rule.min) || (null !== rule.max && canonical > rule.max)) {
                errors.push(this.rangeMessage.replace('{{ value }}', text));
                break;
            }
        }

        return errors;
    };
}

window.AppValidatorSpecValue = AppValidatorSpecValue;
