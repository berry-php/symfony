<?php

declare(strict_types=1);

use Berry\Symfony\BerryExtensions;
use Symfony\Component\VarDumper\VarDumper;

BerryExtensions::install(class_exists(VarDumper::class));
