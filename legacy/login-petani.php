<?php
require __DIR__.'/app/bootstrap.php';
if (current_user()) legacy_redirect(home_url());
require __DIR__.'/app/views/login.php';
