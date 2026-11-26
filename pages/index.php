<?php

/** @var YComAddon $this */

use Redaxo\Core\Backend\Controller;
use Redaxo\Core\View\View;
use Yakamara\YCom\YComAddon;

echo View::title($this->i18n('ycom_title'));

Controller::includeCurrentPageSubPath();
