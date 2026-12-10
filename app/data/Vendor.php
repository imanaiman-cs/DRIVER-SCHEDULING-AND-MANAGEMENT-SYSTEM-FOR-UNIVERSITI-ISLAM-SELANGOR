<?php
// ============================================================
// Vendor (Data Access Layer, SDD_PKG_300) - table `vendor`: a company that hires out buses (UC003 Vendor Bus).
// ============================================================

class Vendor
{
    public static function findAll(): array
    {
        return Database::query('SELECT * FROM vendor ORDER BY name');
    }

    public static function findByID(int $id): ?array
    {
        return Database::queryOne('SELECT * FROM vendor WHERE vendor_id = ?', [$id]);
    }

    public static function create(string $name, string $location, string $phone): int
    {
        Database::execute('INSERT INTO vendor (name, location, phone_no) VALUES (?, ?, ?)', [$name, $location, $phone]);
        return Database::lastInsertId();
    }
}
