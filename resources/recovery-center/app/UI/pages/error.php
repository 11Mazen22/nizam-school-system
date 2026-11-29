<?php

declare(strict_types=1);

use NizamRecovery\UI\View;

/** @var string $title */
/** @var string $lead */
/** @var list<array{label:string,href:string,primary?:bool}> $actions */
/** @var string $icon */
?>
<section class="panel panel-narrow panel-error center">
  <span class="result-icon result-icon-error" aria-hidden="true"><?= View::icon($icon) ?></span>
  <h1><?= View::e($title) ?></h1>
  <p class="lead"><?= View::e($lead) ?></p>

  <div class="actions actions-stack">
    <?php foreach ($actions as $action): ?>
      <a class="btn <?= !empty($action['primary']) ? 'btn-primary' : 'btn-quiet' ?> btn-block"
         href="<?= View::e($action['href']) ?>"><?= View::e($action['label']) ?></a>
    <?php endforeach; ?>
    <?php if ($actions === []): ?>
      <a class="btn btn-primary btn-block" href="/"><?= View::e(__rc('error.retry')) ?></a>
    <?php endif; ?>
  </div>
</section>
