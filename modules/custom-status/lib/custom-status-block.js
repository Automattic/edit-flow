import './editor.scss';
import './style.scss';

import { SelectControl } from '@wordpress/components';
import { compose } from '@wordpress/compose';
import { subscribe, dispatch, select } from '@wordpress/data';
import { withSelect, withDispatch } from '@wordpress/data';
import { PluginPostStatusInfo } from '@wordpress/editor';
import { addFilter } from '@wordpress/hooks';
import { __ } from '@wordpress/i18n';
import { registerPlugin } from '@wordpress/plugins';

/**
 * Map Custom Statuses as options for SelectControl
 */
const statuses = window.EditFlowCustomStatuses.map( s => ( { label: s.name, value: s.slug } ) );

/**
 * Label core's "Save draft" and "Save as pending" buttons "Save", because the post
 * may have a custom status such as Pitch. Changing the label as core renders it
 * leaves React's markup alone, which editing the button's text broke.
 *
 * @see https://github.com/Automattic/Edit-Flow/issues/583
 */
addFilter(
	'i18n.gettext_default',
	'edit-flow/custom-status/save-button-label',
	( translation, text ) =>
		'Save draft' === text || 'Save as pending' === text ? __( 'Save', 'edit-flow' ) : translation
);

/**
 * Subscribe to changes so we can set a default status.
 */
subscribe( function () {
	const postId = select( 'core/editor' ).getCurrentPostId();
	if ( ! postId ) {
		// Post isn't ready yet so don't do anything.
		return;
	}

	// For new posts, we need to force the default custom status.
	// Only update if the current status differs to avoid marking the post as dirty.
	const isCleanNewPost = select( 'core/editor' ).isCleanNewPost();
	if ( isCleanNewPost ) {
		const currentStatus = select( 'core/editor' ).getEditedPostAttribute( 'status' );
		if ( currentStatus !== ef_default_custom_status ) {
			dispatch( 'core/editor' ).editPost( {
				status: ef_default_custom_status,
			} );
		}
	}
} );

/**
 * Custom status component
 * @param object props
 */
const EditFlowCustomPostStati = ( { onUpdate, status } ) => (
	<PluginPostStatusInfo
		className={ `edit-flow-extended-post-status edit-flow-extended-post-status-${ status }` }
	>
		<h4>
			{ status !== 'publish'
				? __( 'Extended Post Status', 'edit-flow' )
				: __( 'Extended Post Status Disabled.', 'edit-flow' ) }
		</h4>

		{ status !== 'publish' ? (
			<SelectControl
				label=""
				value={ status }
				options={ statuses }
				onChange={ onUpdate }
				__next40pxDefaultSize={ true }
				__nextHasNoMarginBottom={ true }
			/>
		) : null }

		<small className="edit-flow-extended-post-status-note">
			{ status !== 'publish'
				? __( 'Note: this will override all status settings above.', 'edit-flow' )
				: __( 'To select a custom status, please unpublish the content first.', 'edit-flow' ) }
		</small>
	</PluginPostStatusInfo>
);

const mapSelectToProps = select => {
	return {
		status: select( 'core/editor' ).getEditedPostAttribute( 'status' ),
	};
};

const mapDispatchToProps = dispatch => {
	return {
		onUpdate( status ) {
			dispatch( 'core/editor' ).editPost( { status } );
		},
	};
};

const plugin = compose(
	withSelect( mapSelectToProps ),
	withDispatch( mapDispatchToProps )
)( EditFlowCustomPostStati );

/**
 * Kick it off
 */
registerPlugin( 'edit-flow-custom-status', {
	icon: 'edit-flow',
	render: plugin,
} );
