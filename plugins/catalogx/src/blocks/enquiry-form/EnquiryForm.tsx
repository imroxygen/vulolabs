/* global enquiryFormData */
import './EnquiryForm.scss';
import { useRef, useState } from 'react';
import { __ } from '@wordpress/i18n';
import axios from 'axios';
import { getApiLink } from '@zyra/core';
import { FormGroupComponent, FormGroupWrapperComponent } from '@zyra/components';
import { TextInput } from '@zyra/inputs';
import { VuloFormEmbed } from 'zyra';

/** Default name/email fields shown when VuloForm isn't active, posted straight to `enquiries`. */
const DefaultEnquiryFields = ({
    productId,
    quantity,
    onSubmitted,
}: {
    productId: string;
    quantity: string;
    onSubmitted: () => void;
}) => {
    const [name, setName] = useState(
        enquiryFormData.default_placeholder.name ?? ''
    );
    const [email, setEmail] = useState(
        enquiryFormData.default_placeholder.email ?? ''
    );
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState('');
    const submittingRef = useRef(false);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (submittingRef.current) {
            return;
        }

        submittingRef.current = true;
        setSubmitting(true);
        setError('');

        axios({
            method: 'POST',
            url: getApiLink(enquiryFormData, 'enquiries'),
            headers: { 'X-WP-Nonce': enquiryFormData.nonce },
            data: { name, email, productId, quantity },
        })
            .then(onSubmitted)
            .catch(() =>
                setError(
                    enquiryFormData.error_strings.required ??
                        __(
                            'Your enquiry could not be sent. Please try again.',
                            'woocommerce-catalog-enquiry'
                        )
                )
            )
            .finally(() => {
                submittingRef.current = false;
                setSubmitting(false);
            });
    };

    return (
        <form
            className="woocommerce-form catalogx-default-enquiry-form"
            method="post"
            onSubmit={handleSubmit}
        >
            <FormGroupWrapperComponent>
                <FormGroupComponent
                    row
                    htmlFor="catalogx-enquiry-name"
                    label={
                        <>
                            {__('Name', 'woocommerce-catalog-enquiry')}
                            <span className="required">*</span>
                        </>
                    }
                    className="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide"
                >
                    <TextInput
                        id="catalogx-enquiry-name"
                        name="name"
                        inputClass="input-text"
                        value={name}
                        required
                        onChange={(val) => setName(String(val))}
                    />
                </FormGroupComponent>
                <FormGroupComponent
                    row
                    htmlFor="catalogx-enquiry-email"
                    label={
                        <>
                            {__('Email', 'woocommerce-catalog-enquiry')}
                            <span className="required">*</span>
                        </>
                    }
                    className="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide"
                >
                    <TextInput
                        type="email"
                        id="catalogx-enquiry-email"
                        name="email"
                        inputClass="input-text"
                        value={email}
                        required
                        onChange={(val) => setEmail(String(val))}
                    />
                </FormGroupComponent>
            </FormGroupWrapperComponent>
            {error && (
                <ul className="woocommerce-error" role="alert">
                    <li>{error}</li>
                </ul>
            )}
            <p className="form-row">
                <button
                    type="submit"
                    className="woocommerce-Button woocommerce-button button"
                    disabled={submitting}
                >
                    {submitting
                        ? __('Please wait…', 'woocommerce-catalog-enquiry')
                        : __('Send enquiry', 'woocommerce-catalog-enquiry')}
                </button>
            </p>
        </form>
    );
};

const EnquiryForm = () => {
    const formData = enquiryFormData;

    const productId =
        document.querySelector<HTMLInputElement>('#product-id-for-enquiry')
            ?.value ?? '';

    const quantity =
        document.querySelector<HTMLInputElement>('.quantity .qty')?.value ??
        '1';

    const isPopup = document
        .getElementById('catalogx-modal')
        ?.classList.contains('popup-enable');

    const closePopup = () => {
        const modal = document.getElementById('catalogx-modal');

        if (modal) {
            modal.style.display = 'none';
        }
    };

    const handleSubmitted = () => {
        if (formData.redirect_url) {
            window.location.href = formData.redirect_url;
        } else {
            closePopup();
        }
    };

    return (
        <div className="form-wrapper">
            {isPopup && (
                <button
                    type="button"
                    className="close-icon"
                    aria-label={__('Close', 'woocommerce-catalog-enquiry')}
                    onClick={closePopup}
                >
                    ×
                </button>
            )}
            <div>{formData.content_before_form}</div>
            {formData.vuloform.installed && formData.vuloform.form_id > 0 ? (
                <VuloFormEmbed
                    formId={formData.vuloform.form_id}
                    apiUrl={formData.apiUrl}
                    className="catalogx-vuloform-embed"
                    queryParams={{
                        product_id: productId,
                        quantity,
                    }}
                    fieldValues={{
                        product_id: productId,
                        quantity,
                    }}
                    onSubmitted={handleSubmitted}
                />
            ) : (
                <DefaultEnquiryFields
                    productId={productId}
                    quantity={quantity}
                    onSubmitted={handleSubmitted}
                />
            )}
            <div>{formData.content_after_form}</div>
        </div>
    );
};

export default EnquiryForm;
