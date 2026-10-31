import { registerBlockType } from '@wordpress/blocks';
import { institution } from '@wordpress/icons';

import Edit from './edit';
import metadata from './block.json';
import './style.scss';
import './editor.scss';

registerBlockType( metadata.name, {
	icon: institution,
	edit: Edit,
	// Dynamic block: markup comes from render.php.
	save: () => null,
} );
