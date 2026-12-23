<?php

/**
 * Displays JSON values as tables.
 *
 * - Select (browse) and SQL results: a JSON cell gets a <details> (collapsed by default) with the value rendered as a table
 *   (the summary keeps the usual shortened text).
 * - Edit form: the table is shown under the field (expanded), the textarea stays as it is.
 *
 * A value is treated as JSON when it is a string starting with "{" or "[" that decodes to an object or array,
 * regardless of the column type (json, jsonb, text, varchar...).
 * Objects render as key/value tables, lists of objects as grids (one column per key), other lists as index/value.
 * String values inside the JSON that hold JSON themselves (double-encoded) are decoded and rendered as nested tables.
 */
class AdminerJsonVarDumper extends Adminer\Plugin
{
    static $optional = true;

    /** Values longer than this (bytes) are not decoded. */
    private const MAX_LENGTH = 2_000_000;

    /** Deeper levels are shown as raw JSON. */
    private const MAX_DEPTH = 32;

    function head($dark = null)
    {
        echo <<<'HTML'
<style>
.jvd summary { cursor: pointer; }
.jvd summary::marker { color: #888; }
.jvd[open] > summary { margin-bottom: .3em; }
.jvd-table { border-collapse: collapse; margin: 0; font-size: inherit; }
.jvd-table th, .jvd-table td { border: 1px solid rgba(128, 128, 128, .35); padding: .15em .4em; vertical-align: top; text-align: left; white-space: normal; }
.jvd-table thead th { background: rgba(128, 128, 128, .18); }
.jvd-table tbody th { background: rgba(128, 128, 128, .09); font-weight: bold; white-space: nowrap; }
.jvd-table th.jvd-idx { color: #888; font-weight: normal; text-align: right; }
.jvd-str { white-space: pre-wrap; word-break: break-word; }
.jvd-num { color: #1a7fc1; font-family: monospace; }
.jvd-bool { color: #b5338a; font-family: monospace; }
.jvd-null, .jvd-empty, .jvd-missing { color: #888; font-style: italic; }
.jvd-type { color: #888; font-weight: normal; font-size: 85%; margin-left: .3em; }
.jvd-toggle { margin: .3em 0; }
#jvd-fieldset .jvd-toggle { margin: 0; }
</style>

HTML;
        // One "Collapse/Expand JSON" button per result table that has JSON cells: in the "JSON" fieldset next to
        // "Action" on the select page, above the table elsewhere (SQL command results).
        echo Adminer\script(<<<'JS'
document.addEventListener('DOMContentLoaded', () => {
    const tables = new Set([...document.querySelectorAll('details.jvd-cell')].map(cell => cell.closest('table')));
    const fieldset = document.getElementById('jvd-fieldset');
    tables.forEach(table => {
        const cells = table.querySelectorAll('details.jvd-cell');
        const button = document.createElement('input');
        button.type = 'button';
        button.className = 'jvd-toggle';
        const label = () => button.value = [...cells].some(cell => cell.open) ? 'Collapse JSON' : 'Expand JSON';
        button.addEventListener('click', () => {
            const open = button.value === 'Expand JSON';
            cells.forEach(cell => cell.open = open);
            label();
        });
        cells.forEach(cell => cell.addEventListener('toggle', label));
        label();
        if (fieldset && fieldset.hidden) {
            fieldset.nextElementSibling?.after(fieldset);
            fieldset.querySelector('div').append(button);
            fieldset.hidden = false;
            return;
        }
        const anchor = table.closest('.scrollable') || table;
        anchor.parentNode.insertBefore(button, anchor);
    });
});
JS);
    }

    /**
     * Hidden "JSON" fieldset for the toggle button. This hook runs before the default one, so the fieldset lands
     * right before "Action"; the script moves it after "Action", fills and shows it when the page has JSON cells.
     * Returning null lets the default "Action" fieldset print.
     */
    function selectActionPrint($indexes)
    {
        echo "<fieldset id='jvd-fieldset' hidden><legend>JSON</legend><div></div></fieldset>\n";

        return null;
    }

    function selectVal($val, $link, $field, $original)
    {
        $json = $this->decode($original);
        if ($json === null) {
            return null;
        }

        $summary = "<code class='jush-json'>" . ($val === '' ? Adminer\h($this->shortLabel($json)) : $val) . '</code>';
        if ($link != '') {
            $summary .= " <a href='" . Adminer\h($link) . "' title='" . Adminer\h($this->lang('Full value')) . "'>↗</a>";
        }

        return "<details class='jvd jvd-cell'><summary>$summary</summary>" . $this->table($json) . '</details>';
    }

    function editHint($table, $field, $value)
    {
        $json = $this->decode($value);
        if ($json === null) {
            return null;
        }

        return "<details class='jvd' open><summary>" . $this->lang('JSON as table')
            . " <span class='jvd-type'>" . Adminer\h($this->shortLabel($json)) . '</span></summary>'
            . $this->table($json) . '</details>';
    }

    /** @return array|null decoded object/array, null when the value is not JSON */
    private function decode($value): ?array
    {
        if (!is_string($value) || strlen($value) > self::MAX_LENGTH) {
            return null;
        }
        $value = trim($value);
        if ($value === '' || ($value[0] !== '{' && $value[0] !== '[')) {
            return null;
        }
        try {
            $json = json_decode($value, false, 512, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            return null;
        }

        // Objects are kept as stdClass while decoding so that {} and [] stay distinguishable; wrap for the type hint.
        return ['value' => $json];
    }

    private function table(array $wrapped): string
    {
        return $this->render($wrapped['value'], 0);
    }

    private function render($value, int $depth): string
    {
        if ($value instanceof stdClass) {
            return $this->renderObject(get_object_vars($value), $depth);
        }
        if (is_array($value)) {
            return $this->renderList($value, $depth);
        }
        // A string holding JSON (double-encoded value): render it as a nested table, marked as a string.
        if ($depth < self::MAX_DEPTH && ($nested = $this->decode($value)) !== null) {
            return "<details class='jvd' open><summary><span class='jvd-type'>"
                . Adminer\h($this->lang('JSON string') . ' ' . $this->shortLabel($nested)) . '</span></summary>'
                . $this->render($nested['value'], $depth + 1) . '</details>';
        }

        return $this->scalar($value);
    }

    private function renderObject(array $props, int $depth): string
    {
        if (!$props) {
            return "<span class='jvd-empty'>{}</span>";
        }
        if ($depth >= self::MAX_DEPTH) {
            return $this->raw($props);
        }

        $html = "<table class='jvd-table'><tbody>";
        foreach ($props as $key => $item) {
            $html .= '<tr><th>' . Adminer\h((string) $key) . '</th><td>' . $this->render($item, $depth + 1) . '</td></tr>';
        }

        return $html . '</tbody></table>';
    }

    private function renderList(array $items, int $depth): string
    {
        if (!$items) {
            return "<span class='jvd-empty'>[]</span>";
        }
        if ($depth >= self::MAX_DEPTH) {
            return $this->raw($items);
        }

        $columns = $this->gridColumns($items);
        if ($columns !== null) {
            $html = "<table class='jvd-table'><thead><tr><th class='jvd-idx'>#</th>";
            foreach ($columns as $column) {
                $html .= '<th>' . Adminer\h((string) $column) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach ($items as $index => $item) {
                $html .= "<tr><th class='jvd-idx'>$index</th>";
                foreach ($columns as $column) {
                    $html .= property_exists($item, (string) $column)
                        ? '<td>' . $this->render($item->{$column}, $depth + 1) . '</td>'
                        : "<td class='jvd-missing'></td>";
                }
                $html .= '</tr>';
            }

            return $html . '</tbody></table>';
        }

        $html = "<table class='jvd-table'><tbody>";
        foreach ($items as $index => $item) {
            $html .= "<tr><th class='jvd-idx'>$index</th><td>" . $this->render($item, $depth + 1) . '</td></tr>';
        }

        return $html . '</tbody></table>';
    }

    /** Columns (union of keys in order of appearance) when every item is a non-empty object, otherwise null. */
    private function gridColumns(array $items): ?array
    {
        $columns = [];
        foreach ($items as $item) {
            if (!$item instanceof stdClass) {
                return null;
            }
            $props = get_object_vars($item);
            if (!$props) {
                return null;
            }
            foreach (array_keys($props) as $key) {
                $columns[(string) $key] = true;
            }
        }

        return array_keys($columns);
    }

    private function scalar($value): string
    {
        if ($value === null) {
            return "<span class='jvd-null'>null</span>";
        }
        if (is_bool($value)) {
            return "<span class='jvd-bool'>" . ($value ? 'true' : 'false') . '</span>';
        }
        if (is_int($value) || is_float($value)) {
            return "<span class='jvd-num'>" . Adminer\h(json_encode($value)) . '</span>';
        }
        if ($value === '') {
            return "<span class='jvd-empty'>\"\"</span>";
        }

        return "<span class='jvd-str'>" . Adminer\h((string) $value) . '</span>';
    }

    private function raw($value): string
    {
        return "<code class='jush-json'>"
            . Adminer\h(json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT))
            . '</code>';
    }

    /** "object(3)" / "array(10)" */
    private function shortLabel(array $wrapped): string
    {
        $value = $wrapped['value'];

        return $value instanceof stdClass
            ? 'object(' . count(get_object_vars($value)) . ')'
            : 'array(' . count($value) . ')';
    }
}
