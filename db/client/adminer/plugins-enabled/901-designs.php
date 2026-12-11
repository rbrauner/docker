<?php

/**
 * Loads the official "designs" plugin with the designs bundled in the image (designs/<name>/adminer.css
 * or adminer-dark.css), chosen on the Adminer settings page (the "config" plugin).
 *
 * ADMINER_DESIGNS (space separated) limits the list, e.g. "nette flat dracula"; empty = all bundled designs.
 *
 * The plugin needs constructor arguments, so it can't go to ADMINER_PLUGINS (the image's plugin-loader refuses it).
 */

require_once 'plugins/designs.php';

$wanted = preg_split('~\s+~', trim((string) getenv('ADMINER_DESIGNS')), -1, PREG_SPLIT_NO_EMPTY);

$designs = [];
foreach (glob('designs/*/adminer{,-dark}.css', GLOB_BRACE) as $css) {
    $name = basename(dirname($css));
    if (!$wanted || in_array($name, $wanted, true)) {
        $designs[$css] = $name;
    }
}
asort($designs);

return new AdminerDesigns($designs, true);
