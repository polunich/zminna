<?php

declare(strict_types=1);

echo '<!DOCTYPE html>';
echo '<html ', get_language_attributes(), '><head><meta charset="UTF-8">';
wp_head();
echo '</head><body><main>';

while (have_posts()) {
    the_post();
    the_title('<h1>', '</h1>');
    the_content();
}

echo '</main>';
wp_footer();
echo '</body></html>';
