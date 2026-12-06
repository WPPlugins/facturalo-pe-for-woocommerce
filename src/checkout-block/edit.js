/**
 * Editor preview for the block. It is not interactive; the real form renders
 * on the frontend via ./frontend.js.
 */
import { useBlockProps } from '@wordpress/block-editor';
import { __ } from '@wordpress/i18n';

export default function Edit() {
	const blockProps = useBlockProps();
	return (
		<div { ...blockProps }>
			<h2 className="wc-block-components-title wc-block-components-checkout-step__title">
				{ __( 'Document information', 'facturalo-pe-for-woocommerce' ) }
			</h2>
			<p>
				{ __(
					'The customer will choose boleta or factura and enter their DNI or RUC during checkout.',
					'facturalo-pe-for-woocommerce'
				) }
			</p>
		</div>
	);
}
