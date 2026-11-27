<?php
declare(strict_types=1);

namespace Coweb\Bundles;

/**
 * WP-CLI: wp coweb-bundles savings
 */
final class Cli
{
    public static function register(): void
    {
        \WP_CLI::add_command('coweb-bundles savings', [self::class, 'savings'], [
            'shortdesc' => 'מדפיס לכל חבילה את מחיר החבילה, שווי הרכיבים בנפרד והחיסכון (לפי המחירים שהלקוח רואה). חבילה יקרה מהרכיבים שלה מסומנת.',
            'synopsis'  => [
                ['type' => 'assoc', 'name' => 'product', 'optional' => true, 'description' => 'חבילה יחידה לפי ID.'],
                ['type' => 'assoc', 'name' => 'format',  'optional' => true, 'default' => 'table', 'options' => ['table', 'json', 'csv']],
                ['type' => 'flag',  'name' => 'strict',  'optional' => true, 'description' => 'לצאת עם קוד שגיאה אם חבילה כלשהי יקרה מהרכיבים שלה (לשימוש בסקריפטים).'],
            ],
        ]);
    }

    /**
     * @param string[]            $args
     * @param array<string,mixed> $assoc
     */
    public static function savings(array $args, array $assoc): void
    {
        $ids = isset($assoc['product']) ? [(int) $assoc['product']] : Contents::bundle_ids();
        $ids = array_values(array_filter($ids, [Contents::class, 'is_bundle']));
        if ($ids === []) {
            \WP_CLI::error('לא נמצאו חבילות (מוצרים עם תכולת חבילה).');
        }

        $rows   = [];
        $dearer = 0;
        foreach ($ids as $id) {
            $product = wc_get_product($id);
            if (!$product instanceof \WC_Product) {
                continue;
            }
            $bundleRows = Contents::rows($id);
            $parts      = Contents::components_total($bundleRows);
            $price      = (float) wc_get_price_to_display($product);
            $missing    = array_filter($bundleRows, static fn($r) => $r['product'] === null || $r['unit_price'] === null);
            $savings    = Contents::savings($product, $bundleRows);
            $diff       = $parts === null ? null : round($price - $parts, 2);

            if ($parts === null) {
                $status = sprintf('רכיב חסר/ללא מחיר (%d)', count($missing));
            } elseif ($diff > 0) {
                $status = 'יקרה מהרכיבים!';
                $dearer++;
            } else {
                $status = 'ok';
            }

            $rows[] = [
                'ID'      => $id,
                'status'  => $product->get_status(),
                'items'   => count($bundleRows),
                'bundle'  => number_format($price, 2, '.', ''),
                'parts'   => $parts === null ? '-' : number_format($parts, 2, '.', ''),
                'savings' => $parts === null ? '-' : number_format((float) $savings['amount'], 2, '.', ''),
                'pct'     => $parts === null ? '-' : $savings['percent'] . '%',
                'check'   => $status,
                'title'   => mb_strimwidth($product->get_name(), 0, 48, '…'),
            ];
        }

        \WP_CLI\Utils\format_items((string) ($assoc['format'] ?? 'table'), $rows, ['ID', 'status', 'items', 'bundle', 'parts', 'savings', 'pct', 'check', 'title']);

        if (($assoc['format'] ?? 'table') === 'table') {
            \WP_CLI::log('');
            \WP_CLI::log(sprintf('סה"כ %d חבילות, %d יקרות מהרכיבים שלהן. המחירים כפי שהלקוח רואה אותם.', count($rows), $dearer));
        }
        if ($dearer > 0) {
            $msg = sprintf('%d חבילות יקרות מקנייה של הרכיבים בנפרד. הלקוח לא רואה בהן שורת חיסכון ולא תגית.', $dearer);
            if (!empty($assoc['strict'])) {
                \WP_CLI::error($msg);
            }
            \WP_CLI::warning($msg);
        }
    }
}
