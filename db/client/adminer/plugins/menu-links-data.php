<?php

/**
 * The "menu-links" plugin with the links swapped: the table name opens the data, the icon before it the structure.
 *
 * Use it instead of "menu-links". It changes only the "Both" option of "Menu table links" on the settings page,
 * the other options work as in the original.
 *
 * Both links contain the table name (hidden in the icon), because other code reads it from them:
 * "tables-filter" from the second link, the Ctrl+K search from the first a.structure or a.view.
 */

require_once __DIR__ . '/menu-links.php';

class AdminerMenuLinksData extends AdminerMenuLinks
{
    public function head($dark = null)
    {
        parent::head($dark);
        // Defaults for designs which don't style the icon
        echo "<style>\n"
            . "#tables .table-structure { font-size: 0; }\n"
            . "#tables .table-structure::before { content: '\\2261'; font-size: 1rem; }\n"
            . "</style>\n";
    }

    public function tablesPrint(array $tables)
    {
        if (
            Adminer\get_setting('menu', 'adminer_config', '')
            || !(Adminer\support('table') || Adminer\support('indexes'))
        ) {
            return parent::tablesPrint($tables);
        }

        $isActive = function (string $table, array $pages): bool {
            foreach ($pages as $page) {
                if (($_GET[$page] ?? null) === $table) {
                    return true;
                }
            }
            return false;
        };

        echo "<ul id='tables'" . Adminer\on('mouseover', 'menuOver') . Adminer\on('mouseout', 'menuOut') . '>';
        foreach ($tables as $table => $status) {
            $table = (string)$table;
            $name = Adminer\adminer()->tableName($status);
            if ($name == '' || !empty($status['dependent'])) {
                continue;
            }
            $view = Adminer\is_view($status);
            $url = fn(string $page): string => Adminer\h(Adminer\ME) . "$page=" . Adminer\url_escape($table);

            echo '<li><a href="' . $url('table') . '"'
                . Adminer\bold(
                    $isActive($table, ['table', 'create', 'indexes', 'foreign', 'trigger', 'check', 'view']),
                    ($view ? 'view' : 'structure') . ' table-structure'
                )
                . " title='" . $this->lang('Show structure') . "'>$name</a> "
                . '<a href="' . $url('select') . '"'
                . Adminer\bold($isActive($table, ['select', 'edit']), 'select' . ($view ? ' view' : ''))
                . " title='" . $this->lang('Select data') . "'>$name</a>\n";
        }
        echo "</ul>\n";

        return true;
    }
}
