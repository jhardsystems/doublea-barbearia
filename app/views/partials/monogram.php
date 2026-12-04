<?php
/** Monograma "AA": duas letras A em traço que se cruzam como lâminas de tesoura. */
$cls = $class ?? '';
$label = $label ?? null;
?>
<svg class="monogram <?= e($cls) ?>" viewBox="0 0 124 84" <?= $label ? 'role="img" aria-label="' . e($label) . '"' : 'aria-hidden="true" focusable="false"' ?>>
  <g fill="none" stroke="currentColor" stroke-linecap="square" stroke-linejoin="miter">
    <path class="mg-a1" pathLength="1" d="M8 80 L40 4 L72 80" />
    <path class="mg-b1" pathLength="1" d="M21 50 H59" />
    <path class="mg-a2" pathLength="1" d="M52 80 L84 4 L116 80" />
    <path class="mg-b2" pathLength="1" d="M65 50 H103" />
  </g>
</svg>
