import {
	Button,
	PanelBody,
	SelectControl,
	TextControl,
	TextareaControl,
	ToggleControl,
} from '@wordpress/components';
import { store as coreStore } from '@wordpress/core-data';
import { useSelect } from '@wordpress/data';
import { __, sprintf } from '@wordpress/i18n';
import { ConditionsControls } from './conditions';
import { useFormFields } from './use-form';

const QUERY = { per_page: 100, status: 'publish', _fields: 'id,title' };

function NotificationPanel( { notification, templates, onChange, onRemove } ) {
	const fields = useFormFields();
	const update = ( changes ) => onChange( { ...notification, ...changes } );
	const text = ( key ) => ( {
		value: notification[ key ] ?? '',
		onChange: ( value ) => update( { [ key ]: value } ),
	} );
	const personal = notification.includePersonal ?? false;

	return (
		<PanelBody
			initialOpen={ false }
			title={ sprintf(
				/* translators: %s: name of the email. */
				__( 'Email: %s', 'dasform' ),
				notification.name || __( '(no name)', 'dasform' )
			) }
		>
			<ToggleControl
				label={ __( 'Send this email', 'dasform' ) }
				checked={ notification.enabled ?? false }
				onChange={ ( enabled ) => update( { enabled } ) }
			/>
			<TextControl
				label={ __( 'Name', 'dasform' ) }
				{ ...text( 'name' ) }
			/>
			<TextControl
				label={ __( 'To', 'dasform' ) }
				help={ __(
					'Separate several addresses with commas. For the person who filled in the form, use the tag of their email field.',
					'dasform'
				) }
				{ ...text( 'to' ) }
			/>
			<TextControl
				label={ __( 'Reply to', 'dasform' ) }
				{ ...text( 'replyTo' ) }
			/>
			<TextControl
				label={ __( 'Subject', 'dasform' ) }
				{ ...text( 'subject' ) }
			/>
			<SelectControl
				label={ __( 'Template', 'dasform' ) }
				value={ notification.templateId ?? 0 }
				options={ [
					{
						value: 0,
						label: __( 'None, use the message below', 'dasform' ),
					},
					...templates.map( ( { id, title } ) => ( {
						value: id,
						label: title.rendered || `#${ id }`,
					} ) ),
				] }
				onChange={ ( templateId ) =>
					update( { templateId: Number( templateId ) } )
				}
			/>
			{ ! notification.templateId && (
				<TextareaControl
					label={ __( 'Message', 'dasform' ) }
					placeholder="{all_fields}"
					{ ...text( 'message' ) }
				/>
			) }
			<p className="dasform-tags">
				{ __( 'Tags you can use:', 'dasform' ) }{ ' ' }
				<code>
					{ [
						'{all_fields}',
						'{form_title}',
						'{site_name}',
						'{admin_email}',
						'{submission_date}',
						'{source_url}',
						...fields.map( ( { name } ) => `{field:${ name }}` ),
					].join( ' ' ) }
				</code>
			</p>
			<ToggleControl
				label={ __(
					'Include personal data in {all_fields}',
					'dasform'
				) }
				checked={ personal }
				onChange={ ( includePersonal ) =>
					update( { includePersonal } )
				}
			/>
			<TextControl
				label={ __( 'From name', 'dasform' ) }
				{ ...text( 'fromName' ) }
			/>
			<TextControl
				type="email"
				label={ __( 'From address', 'dasform' ) }
				help={ __(
					'Leave empty to use the site’s address. Mail servers often reject addresses from other domains.',
					'dasform'
				) }
				{ ...text( 'fromEmail' ) }
			/>
			<ConditionsControls
				label={ __( 'Send only for some answers', 'dasform' ) }
				actions={ [
					__( 'Send', 'dasform' ),
					__( 'Do not send', 'dasform' ),
				] }
				conditions={ notification.conditions ?? {} }
				onChange={ ( conditions ) => update( { conditions } ) }
			/>
			<Button variant="link" isDestructive onClick={ onRemove }>
				{ __( 'Remove email', 'dasform' ) }
			</Button>
		</PanelBody>
	);
}

/**
 * Settings panels for the emails a form sends.
 *
 * @param {Object}                            props
 * @param {Object[]}                          props.notifications Notifications.
 * @param {(notifications: Object[]) => void} props.onChange      Receives the new notifications.
 */
export function NotificationsPanels( { notifications, onChange } ) {
	const templates =
		useSelect(
			( select ) =>
				select( coreStore ).getEntityRecords(
					'postType',
					'dasform_email',
					QUERY
				),
			[]
		) ?? [];

	return (
		<>
			{ notifications.map( ( notification, index ) => (
				<NotificationPanel
					key={ notification.id ?? index }
					notification={ notification }
					templates={ templates }
					onChange={ ( next ) =>
						onChange( notifications.with( index, next ) )
					}
					onRemove={ () =>
						onChange( notifications.toSpliced( index, 1 ) )
					}
				/>
			) ) }
			<PanelBody title={ __( 'Add an email', 'dasform' ) }>
				<Button
					variant="secondary"
					onClick={ () =>
						onChange( [
							...notifications,
							{
								id: `email-${ Date.now().toString( 36 ) }`,
								name: __( 'New email', 'dasform' ),
								enabled: true,
								to: '{admin_email}',
								subject: '{form_title}',
								message: '{all_fields}',
							},
						] )
					}
				>
					{ __( 'Add email', 'dasform' ) }
				</Button>
			</PanelBody>
		</>
	);
}
