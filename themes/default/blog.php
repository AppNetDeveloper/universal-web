<?php
$q = fn(int $n) => blog_page_url($svc, $tag, $n);
?>
<div class="container page-head">
  <h1>Blog</h1>
  <?php if ($tag): ?><p class="meta"><?= e(__('Etiqueta')) ?>: <span class="tag">#<?= e($tag) ?></span> · <a href="<?= e($svc->langPath('/blog')) ?>"><?= e(__('Ver todas')) ?></a></p><?php endif; ?>
</div>
<section class="container section-tight">
  <?php if (!$posts): ?>
    <p class="empty"><?= e(__('Todavía no hay entradas.')) ?></p>
  <?php else: ?>
    <div class="grid cards">
      <?php foreach ($posts as $p) include __DIR__ . '/partials_card.php'; ?>
    </div>
  <?php endif; ?>
  <?php if ($pages > 1): ?>
    <nav class="pagination" aria-label="<?= e(__('Paginación')) ?>">
      <?php if ($page > 1): ?><a href="<?= e($q($page - 1)) ?>" rel="prev">&larr; <?= e(__('Anterior')) ?></a><?php endif; ?>
      <?php foreach (blog_page_numbers((int) $page, (int) $pages) as $n): ?>
        <?php if ($n === null): ?><span class="pagination-gap" aria-hidden="true">…</span>
        <?php elseif ($n === (int) $page): ?><span class="pagination-current" aria-current="page" title="<?= e(__('Página {n} de {total}', ['n' => $n, 'total' => (int) $pages])) ?>"><?= $n ?></span>
        <?php else: ?><a href="<?= e($q($n)) ?>" aria-label="<?= e(__('Página {n}', ['n' => $n])) ?>"><?= $n ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if ($page < $pages): ?><a href="<?= e($q($page + 1)) ?>" rel="next"><?= e(__('Siguiente')) ?> &rarr;</a><?php endif; ?>
    </nav>
  <?php endif; ?>
</section>
