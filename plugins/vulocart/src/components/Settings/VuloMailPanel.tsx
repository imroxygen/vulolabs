/* global vulocartLocalizer */
import { __ } from '@wordpress/i18n';
import { FormGroupWrapperComponent, SectionComponent } from '@zyra/components';
import './vulocloud-ai-panel.scss';

/**
 * Settings → Integrations, VuloMail section. VuloMail is a free plugin of its own: with it a merchant changes the words
 * of each email, and it delivers and logs them (classes/Integrations/VuloMail). VuloCart only links to it.
 */
const VuloMailPanel = () => {
	const { installed, can_activate: canActivate, plugin_url: pluginUrl, templates_url: templatesUrl } = vulocartLocalizer.vulomail;

	let badge = __( 'Not installed', 'vulocart' );
	let action = __( 'Install VuloMail for free', 'vulocart' );

	if ( installed ) {
		badge = __( 'Active', 'vulocart' );
		action = __( 'Edit your emails', 'vulocart' );
	} else if ( canActivate ) {
		badge = __( 'Not active', 'vulocart' );
		action = __( 'Activate VuloMail', 'vulocart' );
	}

	return (
		<div className="settings-section-group">
			<div className="settings-left-section">
				<SectionComponent
					icon="mail"
					title={ __( 'VuloMail', 'vulocart' ) }
					desc={ __( 'A free plugin to write your own emails, and to see whether they were delivered.', 'vulocart' ) }
				/>
			</div>
			<div className="settings-right-section">
				<FormGroupWrapperComponent>
					<div className={ `vc-connect is-${ installed ? 'good' : 'off' }` }>
						<span className="vc-connect-chip" aria-hidden="true">
							<i className="adminfont-mail" />
						</span>
						<div className="vc-connect-text">
							<div className="vc-connect-title">
								{ __( 'Your store’s emails', 'vulocart' ) }
								<span className="vc-connect-pill">{ badge }</span>
							</div>
							<p className="vc-connect-desc">
								{ installed
									? __( 'VuloMail sends the emails of your store and keeps a log. Change the words of each one there, or switch it off.', 'vulocart' )
									: __( 'Your store sends its emails in VuloCart’s own words. Add VuloMail to change them.', 'vulocart' ) }
							</p>
						</div>
						<div className="vc-connect-action">
							<a className="admin-btn btn-purple" href={ installed ? templatesUrl : pluginUrl }>
								{ action }
							</a>
						</div>
					</div>
				</FormGroupWrapperComponent>
			</div>
		</div>
	);
};

export default VuloMailPanel;
