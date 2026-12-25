// A button in the block editor to continue with Open Builder.
( ( { element, plugins, editor, components, data }, { url, label, notice } ) => {
	const go = async () => {
		const store = data.dispatch( 'core/editor' );
		const post = data.select( 'core/editor' );
		if ( post.isEditedPostDirty() || post.isEditedPostNew() ) {
			await store.savePost();
		}
		location.href = url;
	};
	if ( editor.PluginMoreMenuItem ) {
		plugins.registerPlugin( 'wob-switch', { render: () => element.createElement( editor.PluginMoreMenuItem, { onClick: go }, label ) } );
	}
	if ( editor.PluginPostStatusInfo ) {
		plugins.registerPlugin( 'wob-switch-panel', { render: () => element.createElement( editor.PluginPostStatusInfo, null, element.createElement( components.Button, { variant: 'secondary', onClick: go }, label ) ) } );
	}
	if ( notice ) {
		data.dispatch( 'core/notices' ).createWarningNotice( notice, { id: 'wob', isDismissible: false, actions: [ { label, onClick: go } ] } );
	}
} )( window.wp, window.wobSwitch );
