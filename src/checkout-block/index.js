/**
 * Checkout (frontend): registers the "Document information" inner block of the WooCommerce
 * checkout. Only depends on WooCommerce Blocks, so the storefront doesn't load the block editor.
 * The editor registration lives in ./editor.js.
 */
import { registerCheckoutBlock } from '@woocommerce/blocks-checkout';

import metadata from './block.json';
import Frontend from './frontend';

registerCheckoutBlock( {
	// Its parent (block.json) is the list of checkout steps, not the billing address, which
	// WooCommerce hides when it is the same as the shipping address.
	metadata,
	component: Frontend,
} );
