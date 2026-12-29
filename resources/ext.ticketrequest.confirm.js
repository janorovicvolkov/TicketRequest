( function () {
	function getReviewFields( form ) {
		const fields = [];
		const controls = form.querySelectorAll( 'input, select, textarea' );
		controls.forEach( ( control ) => {
			if (
				control.disabled ||
				control.type === 'hidden' ||
				[ 'button', 'image', 'reset', 'submit' ].includes( control.type ) ||
				( [ 'checkbox', 'radio' ].includes( control.type ) && !control.checked )
			) {
				return;
			}
			const label = Array.from( form.querySelectorAll( 'label[for]' ) )
				.find( ( candidate ) => candidate.htmlFor === control.id );
			let value = control instanceof HTMLSelectElement
				? Array.from( control.selectedOptions )
					.map( ( option ) => option.textContent.trim() )
					.filter( Boolean )
					.join( ', ' )
				: control.value.trim();
			if ( !label || !value ) {
				return;
			}
			fields.push( { label: label.textContent.trim(), value: value } );
		} );
		return fields;
	}

	function makeElement( name, className, text ) {
		const element = document.createElement( name );
		if ( className ) {
			element.className = className;
		}
		if ( text !== undefined ) {
			element.textContent = text;
		}
		return element;
	}

	function showReview( form, submitter ) {
		const dialog = makeElement( 'dialog', 'ticketrequest-confirm-dialog' );
		const title = makeElement( 'h2', '', form.dataset.confirmTitle );
		title.id = 'ticketrequest-confirm-title';
		dialog.setAttribute( 'aria-labelledby', title.id );
		const intro = makeElement(
			'p',
			'ticketrequest-confirm-intro',
			mw.msg( 'ticketrequest-confirm-review-intro' )
		);
		const fields = makeElement( 'dl', 'ticketrequest-confirm-fields' );
		getReviewFields( form ).forEach( ( field ) => {
			const item = makeElement( 'div', 'ticketrequest-confirm-field' );
			item.append(
				makeElement( 'dt', '', field.label ),
				makeElement( 'dd', '', field.value )
			);
			fields.append( item );
		} );
		const buttons = makeElement( 'div', 'ticketrequest-confirm-buttons' );
		const cancel = makeElement(
			'button',
			'mw-ui-button',
			mw.msg( 'ticketrequest-confirm-cancel' )
		);
		cancel.type = 'button';
		cancel.addEventListener( 'click', () => dialog.close() );
		const confirm = makeElement(
			'button',
			'mw-ui-button mw-ui-progressive',
			mw.msg( 'ticketrequest-confirm-final' )
		);
		confirm.type = 'button';
		confirm.addEventListener( 'click', () => {
			dialog.close();
			form.dataset.confirmed = 'true';
			if ( typeof form.requestSubmit !== 'function' ) {
				HTMLFormElement.prototype.submit.call( form );
			} else if ( submitter ) {
				form.requestSubmit( submitter );
			} else {
				form.requestSubmit();
			}
		} );
		buttons.append( cancel, confirm );
		dialog.append( title, intro, fields, buttons );
		document.body.append( dialog );
		dialog.addEventListener( 'close', () => dialog.remove(), { once: true } );
		dialog.showModal();
		confirm.focus();
	}
	document.addEventListener( 'submit', ( event ) => {
		const form = event.target;
		if ( !( form instanceof HTMLFormElement ) ||
			!form.classList.contains( 'ticketrequest-confirm-form' ) ) {
			return;
		}
		if ( form.dataset.confirmed === 'true' ) {
			delete form.dataset.confirmed;
			return;
		}
		if ( typeof HTMLDialogElement === 'undefined' ||
			typeof HTMLDialogElement.prototype.showModal !== 'function' ) {
			return;
		}
		event.preventDefault();
		showReview( form, event.submitter );
	}, true );
}() );
