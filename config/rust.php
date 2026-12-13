<?php

return [
    'reads' => array_values(array_filter(array_map('trim', explode(',', (string) env('TOP_RUST_READS', ''))))),
];
