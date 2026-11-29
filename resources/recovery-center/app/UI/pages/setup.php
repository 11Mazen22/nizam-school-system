<?php

declare(strict_types=1);

use NizamRecovery\UI\View;
?>
<section class="panel panel-narrow">
  <span class="result-icon" aria-hidden="true"><?= View::icon('alert') ?></span>
  <h1><?= View::e(__rc('setup.title')) ?></h1>
  <p class="lead"><?= View::e(__rc('setup.lead')) ?></p>

  <ol class="steps-list steps-list-strong">
    <li><?= View::e(__rc('setup.step1')) ?></li>
    <li><?= View::e(__rc('setup.step2')) ?></li>
    <li><?= View::e(__rc('setup.step3')) ?></li>
    <li><?= View::e(__rc('setup.step4')) ?></li>
  </ol>

  <div class="alert alert-warn">
    <?= View::icon('shield') ?>
    <p><?= View::e(__rc('setup.hint')) ?></p>
  </div>
  <p class="muted small"><?= View::e(__rc('setup.os_hint')) ?></p>
  <p class="center"><a class="btn btn-quiet" href="/help"><?= View::icon('help') ?><span><?= View::e(__rc('common.help')) ?></span></a></p>
</section>
