/* global notifimaAppLocalizer */
import React, { useState } from 'react';
import { __ } from '@wordpress/i18n';
import {
    getApiLink,
    getApiResponse,
    sendApiResponse,
} from '@zyra/core';

import {
    TextInput,
    ButtonInput,
    ToggleInput,
    SelectInput,
} from '@zyra/inputs';

import {
    ContainerComponent,
    ColumnComponent,
    FormGroupWrapperComponent,
    FormGroupComponent,
    PopupComponent,
    NavigatorHeaderComponent,
    InformationItemComponent,
} from '@zyra/components';

import { TableCard } from '@zyra/table';

type WebhookStatus = 'active' | 'inactive';

interface Webhook {
    id: number;
    name: string;
    delivery_url: string;
    topic: string;
    status: WebhookStatus;
    secret?: string;
    created_at?: string;
    updated_at?: string;
}

interface TopicOption {
    value: string;
    label: string;
}

interface WebhookForm {
    name: string;
    delivery_url: string;
    topic: string;
    status: WebhookStatus;
    secret: string;
}

interface WebhookResponse {
    id?: number;
    ids?: number[];
    secret?: string;
}

const emptyForm: WebhookForm = {
    name: '',
    delivery_url: '',
    topic: '',
    status: 'active',
    secret: '',
};

const formatLocalDate = (value?: string): string => {
    if (!value) {
        return '-';
    }

    const date = new Date(value.replace(' ', 'T'));

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    const dateFormat = String((notifimaAppLocalizer as any).date_format || 'YYYY-MM-DD');
    const parts: Record<string, string> = {
        YYYY: String(date.getFullYear()),
        YY: String(date.getFullYear()).slice(-2),
        MMMM: date.toLocaleString(undefined, { month: 'long' }),
        MMM: date.toLocaleString(undefined, { month: 'short' }),
        MM: String(date.getMonth() + 1).padStart(2, '0'),
        M: String(date.getMonth() + 1),
        DD: String(date.getDate()).padStart(2, '0'),
        D: String(date.getDate()),
        dddd: date.toLocaleString(undefined, { weekday: 'long' }),
        ddd: date.toLocaleString(undefined, { weekday: 'short' }),
    };

    return dateFormat.replace(
        /YYYY|MMMM|dddd|MMM|ddd|YY|MM|DD|M|D/g,
        (token) => parts[token] || token
    );
};

const WebhooksPanel: React.FC = () => {
    const [webhooks, setWebhooks] = useState<Webhook[]>([]);
    const [isLoading, setIsLoading] = useState(false);
    const [totalRows, setTotalRows] = useState(0);
    const [submitting, setSubmitting] = useState(false);
    const [deleting, setDeleting] = useState(false);

    const [modalOpen, setModalOpen] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);

    const [editId, setEditId] = useState<number | null>(null);
    const [deleteId, setDeleteId] = useState<number | null>(null);

    const [formData, setFormData] = useState<WebhookForm>(emptyForm);
    const [error, setError] = useState<string | null>(null);
    const [validationErrors, setValidationErrors] = useState<Record<string, string>>({});

    const endpoint = getApiLink(notifimaAppLocalizer, 'webhooks');

    const requestHeaders = {
        'X-WP-Nonce': notifimaAppLocalizer.nonce,
    };

    const topicOptions: TopicOption[] =
        notifimaAppLocalizer.webhooks?.topics || [];

    /**
     * Refresh webhook table data.
     */
    const doRefreshTableData = async () => {
        setIsLoading(true);
        setError(null);

        try {
            const data = await getApiResponse<Webhook[]>(endpoint, {
                headers: requestHeaders,
            });

            if (!data) {
                throw new Error('Unable to load webhooks');
            }

            setWebhooks(Array.isArray(data) ? data : []);
            setTotalRows(data.length);
        } catch (err) {
            console.error('Failed to load webhooks:', err);
            setWebhooks([]);
            setTotalRows(0);
            setError(__('Unable to load webhooks.', 'notifima'));
        } finally {
            setIsLoading(false);
        }
    };

    /**
     * Reset form state.
     */
    const resetForm = () => {
        setFormData(emptyForm);
        setEditId(null);
        setError(null);
        setValidationErrors({});
    };

    /**
     * Close add/edit popup.
     */
    const handleCloseForm = () => {
        setModalOpen(false);
        resetForm();
    };

    /**
     * Handle form field changes.
     */
    const handleChange = (name: keyof WebhookForm, value: string) => {
        setFormData((previous) => ({
            ...previous,
            [name]: value,
        }));

        setValidationErrors((previous) => {
            const updated = { ...previous };
            delete updated[name];
            return updated;
        });
    };

    /**
     * Validate webhook form.
     */
    const validateForm = () => {
        const errors: Record<string, string> = {};

        if (!formData.name.trim()) {
            errors.name = __('Name is required.', 'notifima');
        }

        if (!formData.delivery_url.trim()) {
            errors.delivery_url = __('Delivery URL is required.', 'notifima');
        } else {
            try {
                const url = new URL(formData.delivery_url);

                if (!['http:', 'https:'].includes(url.protocol)) {
                    throw new Error('Invalid URL protocol');
                }
            } catch {
                errors.delivery_url = __(
                    'Please enter a valid HTTP or HTTPS URL.',
                    'notifima'
                );
            }
        }

        if (!topicOptions.length) {
            errors.topic = __('No webhook events are currently available.', 'notifima');
        } else if (!formData.topic) {
            errors.topic = __('Select an event.', 'notifima');
        }

        setValidationErrors(errors);

        return Object.keys(errors).length === 0;
    };

    /**
     * Open form for editing.
     */
    const handleEditWebhook = (webhook: Webhook) => {
        setFormData({
            name: webhook.name || '',
            delivery_url: webhook.delivery_url || '',
            topic: webhook.topic || '',
            status: webhook.status || 'active',
            secret: webhook.secret || '',
        });

        setEditId(webhook.id);
        setError(null);
        setValidationErrors({});
        setModalOpen(true);
    };

    /**
     * Create or update webhook.
     */
    const handleSubmit = async () => {
        if (submitting || !validateForm()) {
            return;
        }

        setSubmitting(true);
        setError(null);

        const url = editId
            ? getApiLink(notifimaAppLocalizer, `webhooks/${editId}`)
            : endpoint;

        const commonPayload = {
            name: formData.name.trim(),
            delivery_url: formData.delivery_url.trim(),
            status: formData.status,
            ...(formData.secret.trim() && {
                secret: formData.secret.trim(),
            }),
        };

        const payload = {
            ...commonPayload,
            topic: formData.topic,
        };

        try {
            await sendApiResponse<WebhookResponse>(
                notifimaAppLocalizer,
                url,
                payload,
                { headers: requestHeaders }
            );

            handleCloseForm();
            await doRefreshTableData();
        } catch (err: any) {
            console.error('Failed to save webhook:', err);

            setError(
                err.response?.data?.message ||
                __('Unable to save webhook. Please check your details and try again.', 'notifima')
            );
        } finally {
            setSubmitting(false);
        }
    };

    /**
     * Change webhook status.
     */
    const handleToggleWebhookStatus = async (webhook: Webhook) => {
        const newStatus: WebhookStatus =
            webhook.status === 'active' ? 'inactive' : 'active';

        setError(null);

        try {
            await sendApiResponse(
                notifimaAppLocalizer,
                getApiLink(notifimaAppLocalizer, `webhooks/${webhook.id}`),
                { status: newStatus },
                { headers: requestHeaders }
            );

            await doRefreshTableData();
        } catch (err) {
            console.error('Failed to update webhook status:', err);
            setError(__('Unable to update webhook status.', 'notifima'));
        }
    };

    /**
     * Open delete confirmation.
     */
    const handleDeleteWebhook = (webhook: Webhook) => {
        setDeleteId(webhook.id);
        setDeleteOpen(true);
        setError(null);
    };

    /**
     * Delete webhook.
     */
    const handleDelete = async () => {
        if (!deleteId || deleting) {
            return;
        }

        setDeleting(true);
        setError(null);

        try {
            const response = await fetch(
                getApiLink(notifimaAppLocalizer, `webhooks/${deleteId}`),
                {
                    method: 'DELETE',
                    headers: requestHeaders,
                }
            );

            if (!response.ok) {
                throw new Error(`HTTP error: ${response.status}`);
            }

            setDeleteOpen(false);
            setDeleteId(null);

            await doRefreshTableData();
        } catch (err) {
            console.error('Failed to delete webhook:', err);
            setError(__('Unable to delete webhook.', 'notifima'));
        } finally {
            setDeleting(false);
        }
    };

    /**
     * Table headers.
     */
    const headers = {
        name: {
            label: __('Webhook', 'notifima'),
            width: '75%',
            render: (row: Webhook) => (
                <InformationItemComponent
                    title={row.name}
                    avatar={{ iconClass: 'webhook' }}
                    badges={[
                        {
                            text:
                                row.status === 'active'
                                    ? __('Active', 'notifima')
                                    : __('Inactive', 'notifima'),
                            className:
                                row.status === 'active'
                                    ? 'green'
                                    : 'gray',
                        },
                    ]}
                    descriptions={[
                        {
                            icon: 'external-link',
                            label: __('Delivery URL', 'notifima'),
                            value: row.delivery_url || '-',
                        },
                        {
                            icon: 'clock',
                            label: __('Event', 'notifima'),
                            value: topicOptions.find(
                                (topic) => topic.value === row.topic
                            )?.label || row.topic || '-',
                        },
                        {
                            icon: 'calendar',
                            label: __('Created', 'notifima'),
                            value: formatLocalDate(row.created_at),
                        },
                    ]}
                />
            ),
        },
        action: {
            type: 'action',
            label: __('Action', 'notifima'),
            actions: [
                {
                    label: __('Edit Webhook', 'notifima'),
                    icon: 'edit',
                    onClick: (row: Webhook) => handleEditWebhook(row),
                },
                {
                    label: (row: Webhook) =>
                        row.status === 'active'
                            ? __('Deactivate Webhook', 'notifima')
                            : __('Activate Webhook', 'notifima'),
                    icon: (row: Webhook) =>
                        row.status === 'active' ? 'pause' : 'play',
                    onClick: (row: Webhook) => handleToggleWebhookStatus(row),
                },
                {
                    label: __('Delete Webhook', 'notifima'),
                    icon: 'trash',
                    onClick: (row: Webhook) => handleDeleteWebhook(row),
                },
            ],
        },
    };

    return (
        <>
            <NavigatorHeaderComponent
                headerIcon="webhook"
                headerTitle={__('Webhooks', 'notifima')}
                headerDescription={__(
                    'Connect Notifima to external services by sending event notifications to your webhook URLs.',
                    'notifima'
                )}
                buttons={[
                    {
                        label: __('Add Webhook', 'notifima'),
                        icon: 'plus',
                        onClick: () => {
                            resetForm();
                            setModalOpen(true);
                        },
                    },
                ]}
            />

            {/* Add / Edit Webhook */}
            <PopupComponent
                open={modalOpen}
                onClose={handleCloseForm}
                width={31.25}
                height="auto"
                header={{
                    icon: 'webhook',
                    title: editId
                        ? __('Edit Webhook', 'notifima')
                        : __('Add Webhook', 'notifima'),
                    description: __(
                        'Configure the destination URL and choose which event should trigger webhook deliveries.',
                        'notifima'
                    ),
                }}
                footer={
                    <ButtonInput
                        buttons={[
                            {
                                icon: 'close',
                                text: __('Cancel', 'notifima'),
                                color: 'red',
                                onClick: handleCloseForm,
                            },
                            {
                                icon: 'save',
                                text: submitting
                                    ? __('Saving...', 'notifima')
                                    : __('Save Webhook', 'notifima'),
                                onClick: handleSubmit,
                            },
                        ]}
                    />
                }
            >
                <FormGroupWrapperComponent>
                    <FormGroupComponent
                        label={__('Webhook name', 'notifima')}
                        htmlFor="webhook-name"
                    >
                        <TextInput
                            id="webhook-name"
                            name="name"
                            value={formData.name}
                            onChange={(value) => handleChange('name', value as string)}
                        />
                        {validationErrors.name && (
                            <p className="mw-field-error" role="alert">
                                {validationErrors.name}
                            </p>
                        )}
                    </FormGroupComponent>

                    <FormGroupComponent
                        label={__('Delivery URL', 'notifima')}
                        desc={__(
                            'The URL that will receive webhook event notifications.',
                            'notifima'
                        )}
                        htmlFor="webhook-url"
                    >
                        <TextInput
                            id="webhook-url"
                            name="delivery_url"
                            value={formData.delivery_url}
                            onChange={(value) => handleChange('delivery_url', value as string)}
                        />
                        {validationErrors.delivery_url && (
                            <p className="mw-field-error" role="alert">
                                {validationErrors.delivery_url}
                            </p>
                        )}
                    </FormGroupComponent>

                    <FormGroupComponent
                        label={__('Event', 'notifima')}
                        desc={__(
                            'Choose the event this endpoint should listen for.',
                            'notifima'
                        )}
                        htmlFor="webhook-topic"
                    >
                        <SelectInput
                            name="topic"
                            type="single-select"
                            options={topicOptions}
                            value={formData.topic}
                            onChange={(value) => handleChange('topic', value as string)}
                        />

                        {validationErrors.topic && (
                            <p className="mw-field-error" role="alert">
                                {validationErrors.topic}
                            </p>
                        )}
                    </FormGroupComponent>

                    <FormGroupComponent
                        label={__('Signing Secret', 'notifima')}
                        desc={__(
                            'Optional. Provide your own signing secret. Leave empty to generate one automatically.',
                            'notifima'
                        )}
                        htmlFor="webhook-secret"
                    >
                        <TextInput
                            name="secret"
                            value={formData.secret}
                            onChange={(value) => handleChange('secret', value as string)}
                        />
                    </FormGroupComponent>

                    <FormGroupComponent
                        label={__('Status', 'notifima')}
                        desc={__(
                            'Choose whether this webhook should receive events.',
                            'notifima'
                        )}
                        htmlFor="webhook-status"
                    >
                        <ToggleInput
                            options={[
                                {
                                    key: 'active',
                                    value: 'active',
                                    label: __('Active', 'notifima'),
                                },
                                {
                                    key: 'inactive',
                                    value: 'inactive',
                                    label: __('Inactive', 'notifima'),
                                },
                            ]}
                            value={formData.status}
                            onChange={(value: string) => handleChange('status', value)}
                        />
                    </FormGroupComponent>

                    {error && (
                        <div className="notice notice-error">
                            <p>{error}</p>
                        </div>
                    )}
                </FormGroupWrapperComponent>
            </PopupComponent>

            {/* Delete confirmation */}
            <PopupComponent
                position="lightbox"
                open={deleteOpen}
                onClose={() => {
                    setDeleteOpen(false);
                    setDeleteId(null);
                }}
                width={31.25}
                height="auto"
            >
                <div className="notifima-webhook-delete-confirm">
                    <h3>{__('Delete webhook?', 'notifima')}</h3>
                    <p>
                        {__(
                            'This webhook will no longer receive event notifications. This action cannot be undone.',
                            'notifima'
                        )}
                    </p>

                    <ButtonInput
                        buttons={[
                            {
                                icon: 'close',
                                text: __('Cancel', 'notifima'),
                                color: 'red',
                                onClick: () => {
                                    setDeleteOpen(false);
                                    setDeleteId(null);
                                },
                            },
                            {
                                icon: 'delete',
                                text: deleting
                                    ? __('Deleting...', 'notifima')
                                    : __('Delete', 'notifima'),
                                onClick: handleDelete,
                            },
                        ]}
                    />
                </div>
            </PopupComponent>

            {/* Webhooks table */}
            <ContainerComponent general>
                <ColumnComponent>
                    {error && !modalOpen && (
                        <div className="notice notice-error">
                            <p>{error}</p>
                        </div>
                    )}

                    <TableCard
                        headers={headers}
                        variant="transparent"
                        hideHeader
                        rows={webhooks}
                        totalRows={totalRows}
                        isLoading={isLoading}
                        onQueryUpdate={doRefreshTableData}
                        showMenu={false}
                    />
                </ColumnComponent>
            </ContainerComponent>
        </>
    );
};

export default WebhooksPanel;
