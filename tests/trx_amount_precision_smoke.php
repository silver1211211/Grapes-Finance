<?php

require __DIR__ . '/../vendor/autoload.php';

use App\Support\TrxAmount;

if (TrxAmount::toSun('15') !== 15_000_000) {
    throw new RuntimeException('Whole-number withdrawal conversion failed.');
}

if (TrxAmount::toSun('15.477565') !== 15_477_565) {
    throw new RuntimeException('Six-decimal withdrawal conversion failed.');
}

try {
    TrxAmount::toSun('15.4775654');
    throw new RuntimeException('Seven-decimal withdrawal was not rejected.');
} catch (InvalidArgumentException) {
    // Expected.
}

if (TrxAmount::toSunFloor('86.90159783') !== 86_901_597) {
    throw new RuntimeException('Internal balance was not safely truncated to SUN precision.');
}

if (TrxAmount::toSunFloor('15.578819232') !== 15_578_819) {
    throw new RuntimeException('Withdrawal limit was not safely truncated to SUN precision.');
}

echo "trx amount precision smoke: OK\n";
