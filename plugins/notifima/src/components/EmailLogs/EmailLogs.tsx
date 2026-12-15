/* global notifimaAppLocalizer */
import { __ } from '@wordpress/i18n';
import './email-logs.scss';

interface Feature {
    icon: string;
    title: string;
    description: string;
}

const FEATURES: Feature[] = [
    {
        icon: 'email-alt',
        title: __( 'Never miss a restock alert', 'woocommerce-product-stock-alert' ),
        description: __(
            'See exactly which back-in-stock notification emails were sent, delivered, opened, or bounced for every subscriber.',
            'woocommerce-product-stock-alert'
        ),
    },
    {
        icon: 'warning',
        title: __( 'Catch delivery failures early', 'woocommerce-product-stock-alert' ),
        description: __(
            'Spot bounced or blocked restock emails before customers complain, and resend a failed notification in one click.',
            'woocommerce-product-stock-alert'
        ),
    },
    {
        icon: 'index-card',
        title: __( 'One log for every store email', 'woocommerce-product-stock-alert' ),
        description: __(
            'Back-in-stock alerts sit alongside every other transactional and WooCommerce email your store sends, in a single searchable log.',
            'woocommerce-product-stock-alert'
        ),
    },
    {
        icon: 'media-text',
        title: __( 'Full email content, on demand', 'woocommerce-product-stock-alert' ),
        description: __(
            'Open the exact HTML that was sent to a subscriber to confirm pricing, stock status, and links were correct at send time.',
            'woocommerce-product-stock-alert'
        ),
    },
];

const EmailLogs = () => {
    const vulomail = notifimaAppLocalizer.vulomail ?? {
        is_vulomail_active: false,
        install_url: '',
        email_logs_url: '',
    };
    const isVuloMailActive = Boolean( vulomail.is_vulomail_active );

    if ( isVuloMailActive ) {
        return (
            <section className="nf-el-hero is-active">
                <div className="nf-el-hero-text">
                    <span className="nf-el-pill is-active">
                        <i className="dashicons dashicons-yes-alt" aria-hidden="true" />
                        { __( 'VuloMail', 'woocommerce-product-stock-alert' ) }
                    </span>
                    <h1>{ __( 'VuloMail is installed and active', 'woocommerce-product-stock-alert' ) }</h1>
                    <p>
                        { __(
                            'Every back-in-stock email Notifima sends is already being logged there - open VuloMail’s Email Logs to see delivery status, content, and history.',
                            'woocommerce-product-stock-alert'
                        ) }
                    </p>
                    <a className="nf-el-btn" href={ vulomail.email_logs_url }>
                        <i className="dashicons dashicons-list-view" aria-hidden="true" />
                        { __( 'Open VuloMail Email Logs', 'woocommerce-product-stock-alert' ) }
                    </a>
                </div>
                <span className="nf-el-hero-badge is-active">
                    <i className="dashicons dashicons-yes-alt" aria-hidden="true" />
                </span>
            </section>
        );
    }

    return (
        <>
            <section className="nf-el-hero">
                <div className="nf-el-hero-text">
                    <span className="nf-el-pill">
                        <i className="dashicons dashicons-email-alt" aria-hidden="true" />
                        { __( 'VuloMail', 'woocommerce-product-stock-alert' ) }
                    </span>
                    <h1>
                        { __(
                            'Track every back-in-stock email Notifima sends',
                            'woocommerce-product-stock-alert'
                        ) }
                    </h1>
                    <p>
                        { __(
                            'Notifima sends restock notification emails, but it doesn’t keep a log of them. Install VuloMail - our free email logging plugin - to see the delivery status, content, and history of every notification Notifima sends.',
                            'woocommerce-product-stock-alert'
                        ) }
                    </p>
                    <div className="nf-el-hero-actions">
                        <a className="nf-el-btn is-large" href={ vulomail.install_url }>
                            <i className="dashicons dashicons-download" aria-hidden="true" />
                            { __( 'Install VuloMail for free', 'woocommerce-product-stock-alert' ) }
                        </a>
                        <span className="nf-el-note">
                            <i className="dashicons dashicons-shield" aria-hidden="true" />
                            { __( 'Free & built by MultiVendorX', 'woocommerce-product-stock-alert' ) }
                        </span>
                    </div>
                </div>
                <span className="nf-el-hero-badge">
                    <i className="dashicons dashicons-email-alt" aria-hidden="true" />
                </span>
            </section>

            <div className="nf-el-features">
                { FEATURES.map( ( feature ) => (
                    <div className="nf-el-feature" key={ feature.title }>
                        <span className="nf-el-feature-icon">
                            <i className={ `dashicons dashicons-${ feature.icon }` } aria-hidden="true" />
                        </span>
                        <div className="nf-el-feature-body">
                            <strong>{ feature.title }</strong>
                            <span>{ feature.description }</span>
                        </div>
                    </div>
                ) ) }
            </div>

            <section className="nf-el-cta">
                <div>
                    <h3>{ __( 'Set it up once, see every email forever', 'woocommerce-product-stock-alert' ) }</h3>
                    <p>
                        { __(
                            'Installing VuloMail takes a minute and needs no configuration - Notifima’s emails start appearing in its log right away.',
                            'woocommerce-product-stock-alert'
                        ) }
                    </p>
                </div>
                <a className="nf-el-btn is-light" href={ vulomail.install_url }>
                    <i className="dashicons dashicons-download" aria-hidden="true" />
                    { __( 'Install VuloMail for free', 'woocommerce-product-stock-alert' ) }
                </a>
            </section>
        </>
    );
};

export default EmailLogs;
