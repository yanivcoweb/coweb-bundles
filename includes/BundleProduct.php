<?php
declare(strict_types=1);

namespace Coweb\Bundles;

/**
 * The "חבילה" product type: an ordinary simple product (own price, stock, shipping, one
 * line in the cart) whose contents are listed in the "חבילה" tab of the product data box.
 */
class BundleProduct extends \WC_Product_Simple
{
    public function get_type()
    {
        return Contents::TYPE;
    }
}
