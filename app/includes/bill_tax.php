<?php

function billTaxSettings(PDO $conn): array
{
    $settings = $conn->query("SELECT setting_key, setting_value FROM settings
        WHERE setting_key IN ('gst_enabled', 'gst_rate', 'gstin')")->fetchAll(PDO::FETCH_KEY_PAIR);
    return [
        ($settings['gst_enabled'] ?? '0') === '1',
        (float)($settings['gst_rate'] ?? 0),
        strtoupper(trim($settings['gstin'] ?? ''))
    ];
}

function billTaxTotals(float $subtotal, float $discount, bool $enabled, float $rate): array
{
    if ($enabled && (!is_finite($rate) || $rate <= 0 || $rate > 100)) {
        throw new DomainException("Please check the GST rate in Settings.");
    }
    $taxable = round($subtotal - $discount, 2);
    $gst = $enabled ? round($taxable * $rate / 100, 2) : 0.0;
    return [$taxable, $gst, round($taxable + $gst, 2)];
}
