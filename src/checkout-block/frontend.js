/**
 * "Document information" — the interactive checkout form.
 *
 * Uses WooCommerce's own ValidatedTextInput so the fields (and their inline
 * error messages) look exactly like the rest of the checkout in any theme.
 * Boleta shows DNI; Factura shows RUC + razón social + dirección fiscal.
 * Values are pushed to the order through the Store API extension channel
 * ("facturalo" namespace) and re-validated server-side.
 */
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useDispatch, useSelect } from '@wordpress/data';
import { ValidatedTextInput } from '@woocommerce/blocks-checkout';
import { CHECKOUT_STORE_KEY, VALIDATION_STORE_KEY } from '@woocommerce/block-data';

const NS = 'facturalo';
const onlyDigits = ( v ) => ( v || '' ).replace( /\D/g, '' );

export default function Frontend() {
	const [ receiptType, setReceiptType ] = useState( 'boleta' );
	const [ dni, setDni ] = useState( '' );
	const [ ruc, setRuc ] = useState( '' );
	const [ businessName, setBusinessName ] = useState( '' );
	const [ fiscalAddress, setFiscalAddress ] = useState( '' );

	const checkoutIsProcessing = useSelect(
		( select ) => select( CHECKOUT_STORE_KEY ).isProcessing(),
		[]
	);

	const { setValidationErrors, clearValidationError } =
		useDispatch( VALIDATION_STORE_KEY );
	const { setExtensionData } = useDispatch( CHECKOUT_STORE_KEY );

	const isFactura = receiptType === 'factura';

	// Store the values in the checkout extension data so they are submitted
	// with the "Realizar el pedido" request as extensions[facturalo].
	useEffect( () => {
		setExtensionData( NS, {
			receiptType,
			dni: onlyDigits( dni ),
			ruc: onlyDigits( ruc ),
			businessName,
			fiscalAddress,
		} );
	}, [
		setExtensionData,
		receiptType,
		dni,
		ruc,
		businessName,
		fiscalAddress,
	] );

	// Keep the checkout-level validation store in sync so the
	// "Realizar el pedido" button is blocked while data is missing.
	useEffect( () => {
		const errors = {};
		const set = ( key, message ) => {
			errors[ key ] = { message, hidden: true };
		};

		if ( isFactura ) {
			if ( onlyDigits( ruc ).length !== 11 ) {
				set(
					`${ NS }_ruc`,
					__(
						'The RUC is required and must have 11 digits.',
						'facturalo-pe-for-woocommerce'
					)
				);
			}
			if ( ! businessName.trim() ) {
				set(
					`${ NS }_business_name`,
					__(
						'The business name is required.',
						'facturalo-pe-for-woocommerce'
					)
				);
			}
			if ( ! fiscalAddress.trim() ) {
				set(
					`${ NS }_fiscal_address`,
					__(
						'The fiscal address is required.',
						'facturalo-pe-for-woocommerce'
					)
				);
			}
		} else if ( onlyDigits( dni ).length !== 8 ) {
			set(
				`${ NS }_dni`,
				__(
					'The DNI is required and must have 8 digits.',
					'facturalo-pe-for-woocommerce'
				)
			);
		}

		[
			`${ NS }_dni`,
			`${ NS }_ruc`,
			`${ NS }_business_name`,
			`${ NS }_fiscal_address`,
		].forEach( ( key ) => {
			if ( ! errors[ key ] ) {
				clearValidationError( key );
			}
		} );
		if ( Object.keys( errors ).length ) {
			setValidationErrors( errors );
		}
	}, [
		isFactura,
		dni,
		ruc,
		businessName,
		fiscalAddress,
		setValidationErrors,
		clearValidationError,
	] );

	return (
		<div className="wc-block-components-checkout-step facturalo-comprobante-block">
			<h2 className="wc-block-components-title wc-block-components-checkout-step__title">
				{ __( 'Document information', 'facturalo-pe-for-woocommerce' ) }
			</h2>

			<div className="wc-block-components-checkout-step__content">
				<div className="facturalo-receipt-field">
					<label htmlFor="facturalo-receipt-type">
						{ __( 'Receipt type', 'facturalo-pe-for-woocommerce' ) }
					</label>
					<select
						id="facturalo-receipt-type"
						value={ receiptType }
						disabled={ checkoutIsProcessing }
						onChange={ ( e ) => setReceiptType( e.target.value ) }
					>
						<option value="boleta">
							{ __( 'Boleta', 'facturalo-pe-for-woocommerce' ) }
						</option>
						<option value="factura">
							{ __( 'Factura', 'facturalo-pe-for-woocommerce' ) }
						</option>
					</select>
				</div>

				{ ! isFactura && (
					<ValidatedTextInput
						id={ `${ NS }_dni` }
						name={ `${ NS }_dni` }
						label={ __( 'DNI', 'facturalo-pe-for-woocommerce' ) }
						value={ dni }
						required
						maxLength={ 8 }
						onChange={ ( value ) => setDni( onlyDigits( value ) ) }
						customValidityMessage={ ( validity ) => {
							if ( validity.valueMissing ) {
								return __(
									'The DNI is required.',
									'facturalo-pe-for-woocommerce'
								);
							}
							if ( onlyDigits( dni ).length !== 8 ) {
								return __(
									'The DNI must have 8 digits.',
									'facturalo-pe-for-woocommerce'
								);
							}
							return '';
						} }
					/>
				) }

				{ isFactura && (
					<>
						<ValidatedTextInput
							id={ `${ NS }_ruc` }
							name={ `${ NS }_ruc` }
							label={ __( 'RUC', 'facturalo-pe-for-woocommerce' ) }
							value={ ruc }
							required
							maxLength={ 11 }
							onChange={ ( value ) => setRuc( onlyDigits( value ) ) }
							customValidityMessage={ ( validity ) => {
								if ( validity.valueMissing ) {
									return __(
										'The RUC is required.',
										'facturalo-pe-for-woocommerce'
									);
								}
								if ( onlyDigits( ruc ).length !== 11 ) {
									return __(
										'The RUC must have 11 digits.',
										'facturalo-pe-for-woocommerce'
									);
								}
								return '';
							} }
						/>

						<ValidatedTextInput
							id={ `${ NS }_business_name` }
							name={ `${ NS }_business_name` }
							label={ __(
								'Business name',
								'facturalo-pe-for-woocommerce'
							) }
							value={ businessName }
							required
							onChange={ setBusinessName }
						/>

						<ValidatedTextInput
							id={ `${ NS }_fiscal_address` }
							name={ `${ NS }_fiscal_address` }
							label={ __(
								'Fiscal address',
								'facturalo-pe-for-woocommerce'
							) }
							value={ fiscalAddress }
							required
							onChange={ setFiscalAddress }
						/>
					</>
				) }
			</div>
		</div>
	);
}
