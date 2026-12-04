<?php
declare(strict_types=1);

namespace DoubleA;

/** Cria as tabelas a partir de database/schema.{mysql,sqlite}.sql (idempotente). */
final class Schema
{
    public static function install(Database $db): void
    {
        $file = APP_ROOT . '/database/schema.' . ($db->driver() === 'sqlite' ? 'sqlite' : 'mysql') . '.sql';
        $schema = (string) file_get_contents($file);
        foreach (preg_split('/;\s*(\r?\n|$)/', $schema) ?: [] as $stmt) {
            $sql = trim(preg_replace('/^\s*--.*$/m', '', $stmt) ?? '');
            if ($sql !== '') {
                $db->pdo()->exec($sql);
            }
        }
        for ($d = 1; $d <= 7; $d++) {
            if ($db->value('SELECT 1 FROM business_hours WHERE weekday = ?', [$d]) === null) {
                $db->insert('business_hours', ['weekday' => $d, 'is_open' => 0, 'opens_at' => '09:00', 'closes_at' => '19:00']);
            }
        }
    }
}
