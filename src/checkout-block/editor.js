/**
 * Block editor: registers the "Document information" block so it can be placed in the
 * Checkout page. The editor shows a static preview (./edit.js).
 */
import { registerBlockType } from '@wordpress/blocks';

import metadata from './block.json';
import Edit from './edit';

registerBlockType( metadata, {
	edit: Edit,
	save: () => null,
} );
