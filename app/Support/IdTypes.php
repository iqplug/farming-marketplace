<?php

namespace IqpBox\Support;

/**
 * v15.11 The identity documents a seller or rider may use. One list for the rider application, the seller ID check,
 * the admin pages and the apps (sent in /api/settings.php as id_types).
 * 'auto' = the partner (Dojah) can check the number against the government record, once switched on.
 * 'rider' = accepted on the rider application (with a photo of the document that staff compare with the selfie).
 */
final class IdTypes
{
    public const TYPES = [
        'nin'             => ['label' => 'NIN (National Identity Number)', 'short' => 'NIN', 'hint' => '11 digits', 're' => '/^\d{11}$/', 'auto' => true, 'rider' => true],
        'passport'        => ['label' => 'International passport', 'short' => 'Passport', 'hint' => 'For example A12345678', 're' => '/^[A-Z0-9]{6,9}$/', 'auto' => true, 'rider' => true],
        'drivers_licence' => ['label' => "Driver's licence", 'short' => "Driver's licence", 'hint' => 'For example ABC12345AA67', 're' => '/^[A-Z0-9]{8,15}$/', 'auto' => true, 'rider' => true],
        'voters_card'     => ['label' => "Voter's card (PVC)", 'short' => "Voter's card", 'hint' => 'The VIN printed on the card', 're' => '/^[A-Z0-9]{16,24}$/', 'auto' => true, 'rider' => true],
        'bvn'             => ['label' => 'BVN (Bank Verification Number)', 'short' => 'BVN', 'hint' => '11 digits', 're' => '/^\d{11}$/', 'auto' => true, 'rider' => false],
        'national_id'     => ['label' => 'National ID card from another country', 'short' => 'National ID', 'hint' => 'The number on the card', 're' => '/^[A-Z0-9]{5,20}$/', 'auto' => false, 'rider' => true],
    ];

    public static function clean(string $number): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $number));
    }

    /** Throws a plain message if the type is unknown or the number does not look right; returns the cleaned number. */
    public static function validate(string $type, string $number): string
    {
        $t = self::TYPES[$type] ?? null;
        if (!$t) throw new \DomainException('Choose the type of ID.');
        $n = self::clean($number);
        if (!preg_match($t['re'], $n)) throw new \DomainException('Check your ' . $t['short'] . ' number (' . $t['hint'] . ').');
        return $n;
    }

    public static function short(?string $type): string
    {
        return self::TYPES[$type ?? 'nin']['short'] ?? 'ID';
    }

    /** For the apps: [{id, label, hint, auto, rider}] */
    public static function forApps(): array
    {
        $out = [];
        foreach (self::TYPES as $k => $t) $out[] = ['id' => $k, 'label' => $t['label'], 'hint' => $t['hint'], 'auto' => $t['auto'], 'rider' => $t['rider']];
        return $out;
    }
}
