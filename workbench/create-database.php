<?php

/*
 * MySQL tidak membuat database sendiri: buat database playground sebelum dikosongkan dan diisi ulang.
 * Pengaturannya dari "env" di testbench.yaml.
 */
require __DIR__.'/../vendor/autoload.php';

$env = Symfony\Component\Yaml\Yaml::parseFile(__DIR__.'/../testbench.yaml')['env'];

$pdo = new PDO("mysql:host={$env['DB_HOST']};port={$env['DB_PORT']}", $env['DB_USERNAME'], (string) $env['DB_PASSWORD']);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$env['DB_DATABASE']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

echo "Database {$env['DB_DATABASE']} siap.".PHP_EOL;
