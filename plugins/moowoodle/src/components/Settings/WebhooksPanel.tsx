/* global appLocalizer */
import React, { useState } from 'react';
import axios from 'axios';
import { __ } from '@wordpress/i18n';
import { getApiLink } from '@zyra/core';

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

const formatWordPressDate = (value?: string): string => {
    if (!value) {
        return '-';
    }

    const date = new Date(value.replace(' ', 'T'));

    if (Number.isNaN(date.getTime())) {
        return value;
    }

    const format = String((appLocalizer as any).date_format || 'YYYY-MM-DD');
    const tokens: Record<string, string> = {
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

    return format.replace(
        /YYYY|MMMM|dddd|MMM|ddd|YY|MM|DD|M|D/g,
        (token) => tokens[token] || token
    );
};

const normalizeTopic = (topic: string): string =>
    topic.replace(/[^a-z0-9]/gi, '').toLowerCase();

const resolveTopicValue = (
    topic: string,
    topicOptions: TopicOption[]
): string => {
    const exact = topicOptions.find((option) => option.value === topic);

    if (exact) {
        return exact.value;
    }

    const normalizedTopic = normalizeTopic(topic);
    return (
        topicOptions.find(
            (option) => normalizeTopic(option.value) === normalizedTopic
        )?.value || topic
    );
};

const formatTopicLabel = (
    topic: string,
    topicOptions: TopicOption[]
): string => {
    const resolvedTopic = resolveTopicValue(topic, topicOptions);
    return (
        topicOptions.find((option) => option.value === resolvedTopic)?.label ||
        topic.replace(/[._-]+/g, ' ').replace(/\b\w/g, (character) =>
            character.toUpperCase()
        )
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

    const endpoint = getApiLink(appLocalizer, 'webhooks');

    const requestHeaders = {
        'X-WP-Nonce': appLocalizer.nonce,
    };

    const topicOptions: TopicOption[] = (
        (appLocalizer as any).webhooks?.topics || []
    ).map((topic: TopicOption) => ({
        value: String(topic.value),
        label: String(topic.label),
    }));

    /**
     * Refresh webhook table data.
     */
    const doRefreshTableData = async () => {
        setIsLoading(true);
        setError(null);

        try {
            const response = await fetch(endpoint, { headers: requestHeaders });

            if (!response.ok) {
                throw new Error(`HTTP error: ${response.status}`);
            }

            const data: Webhook[] = await response.json();

            setWebhooks(Array.isArray(data) ? data : []);
            setTotalRows(Number(response.headers.get('X-WP-Total') ?? 0));
        } catch (err) {
            console.error('Failed to load webhooks:', err);
            setWebhooks([]);
            setTotalRows(0);
            setError(__('Unable to load webhooks.', 'moowoodle'));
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
            errors.name = __('Name is required.', 'moowoodle');
        }

        if (!formData.delivery_url.trim()) {
            errors.delivery_url = __('Delivery URL is required.', 'moowoodle');
        } else {
            try {
                const url = new URL(formData.delivery_url);

                if (!['http:', 'https:'].includes(url.protocol)) {
                    throw new Error('Invalid URL protocol');
                }
            } catch {
                errors.delivery_url = __(
                    'Please enter a valid HTTP or HTTPS URL.',
                    'moowoodle'
                );
            }
        }

        if (!topicOptions.length) {
            errors.topic = __('No webhook events are currently available.', 'moowoodle');
        } else if (!formData.topic) {
            errors.topic = __('Select an event.', 'moowoodle');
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
            topic: webhook.topic
                ? resolveTopicValue(webhook.topic, topicOptions)
                : '',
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
            ? getApiLink(appLocalizer, `webhooks/${editId}`)
            : endpoint;

        const commonPayload = {
            name: formData.name.trim(),
            delivery_url: formData.delivery_url.trim(),
            status: formData.status,
            ...(formData.secret.trim() && {
                secret: formData.secret.trim(),
            }),
        };

        const payload = editId
            ? { ...commonPayload, topic: formData.topic }
            : { ...commonPayload, topics: [formData.topic] };

        try {
            await axios.post<WebhookResponse>(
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
                __('Unable to save webhook. Please check your details and try again.', 'moowoodle')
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
            await axios.post(
                getApiLink(appLocalizer, `webhooks/${webhook.id}`),
                { status: newStatus },
                { headers: requestHeaders }
            );

            await doRefreshTableData();
        } catch (err) {
            console.error('Failed to update webhook status:', err);
            setError(__('Unable to update webhook status.', 'moowoodle'));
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
            await axios.delete(
                getApiLink(appLocalizer, `webhooks/${deleteId}`),
                { headers: requestHeaders }
            );

            setDeleteOpen(false);
            setDeleteId(null);

            await doRefreshTableData();
        } catch (err) {
            console.error('Failed to delete webhook:', err);
            setError(__('Unable to delete webhook.', 'moowoodle'));
        } finally {
            setDeleting(false);
        }
    };

    /**
     * Table headers.
     */
    const headers = {
        name: {
            label: __('Webhook', 'moowoodle'),
            width: '75%',
            render: (row: Webhook) => (
                <InformationItemComponent
                    title={row.name}
                    avatar={{ iconClass: 'webhook' }}
                    badges={[
                        {
                            text:
                                row.status === 'active'
                                    ? __('Active', 'moowoodle')
                                    : __('Inactive', 'moowoodle'),
                            className:
                                row.status === 'active'
                                    ? 'green'
                                    : 'gray',
                        },
                    ]}
                    descriptions={[
                        {
                            icon: 'external-link',
                            label: __('Delivery URL', 'moowoodle'),
                            value: row.delivery_url || '-',
                        },
                        {
                            icon: 'clock',
                            label: __('Event', 'moowoodle'),
                            value: row.topic
                                ? formatTopicLabel(row.topic, topicOptions)
                                : '-',
                        },
                        {
                            icon: 'calendar',
                            label: __('Created', 'moowoodle'),
                            value: formatWordPressDate(row.created_at),
                        },
                    ]}
                />
            ),
        },
        action: {
            type: 'action',
            label: __('Action', 'moowoodle'),
            actions: [
                {
                    label: __('Edit Webhook', 'moowoodle'),
                    icon: 'edit',
                    onClick: (row: Webhook) => handleEditWebhook(row),
                },
                {
                    label: (row: Webhook) =>
                        row.status === 'active'
                            ? __('Deactivate Webhook', 'moowoodle')
                            : __('Activate Webhook', 'moowoodle'),
                    icon: (row: Webhook) =>
                        row.status === 'active' ? 'pause' : 'play',
                    onClick: (row: Webhook) => handleToggleWebhookStatus(row),
                },
                {
                    label: __('Delete Webhook', 'moowoodle'),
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
                headerTitle={__('Webhooks', 'moowoodle')}
                headerDescription={__(
                    'Connect MooWoodle to external services by sending event notifications to your webhook URLs.',
                    'moowoodle'
                )}
                buttons={[
                    {
                        label: __('Add Webhook', 'moowoodle'),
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
                        ? __('Edit Webhook', 'moowoodle')
                        : __('Add Webhook', 'moowoodle'),
                    description: __(
                        'Configure the destination URL and choose which event should trigger webhook deliveries.',
                        'moowoodle'
                    ),
                }}
                footer={
                    <ButtonInput
                        buttons={[
                            {
                                icon: 'close',
                                text: __('Cancel', 'moowoodle'),
                                color: 'red',
                                onClick: handleCloseForm,
                            },
                            {
                                icon: 'save',
                                text: submitting
                                    ? __('Saving...', 'moowoodle')
                                    : __('Save Webhook', 'moowoodle'),
                                onClick: handleSubmit,
                            },
                        ]}
                    />
                }
            >
                <FormGroupWrapperComponent>
                    <FormGroupComponent
                        label={__('Webhook name', 'moowoodle')}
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
                        label={__('Delivery URL', 'moowoodle')}
                        desc={__(
                            'The URL that will receive webhook event notifications.',
                            'moowoodle'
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
                        label={__('Event', 'moowoodle')}
                        desc={__(
                            'Choose the event this endpoint should listen for.',
                            'moowoodle'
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
                        label={__('Signing Secret', 'moowoodle')}
                        desc={__(
                            'Optional. Provide your own signing secret. Leave empty to generate one automatically.',
                            'moowoodle'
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
                        label={__('Status', 'moowoodle')}
                        desc={__(
                            'Choose whether this webhook should receive events.',
                            'moowoodle'
                        )}
                        htmlFor="webhook-status"
                    >
                        <ToggleInput
                            options={[
                                {
                                    key: 'active',
                                    value: 'active',
                                    label: __('Active', 'moowoodle'),
                                },
                                {
                                    key: 'inactive',
                                    value: 'inactive',
                                    label: __('Inactive', 'moowoodle'),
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
                <div className="mw-webhook-delete-confirm">
                    <h3>{__('Delete webhook?', 'moowoodle')}</h3>
                    <p>
                        {__(
                            'This webhook will no longer receive event notifications. This action cannot be undone.',
                            'moowoodle'
                        )}
                    </p>

                    <ButtonInput
                        buttons={[
                            {
                                icon: 'close',
                                text: __('Cancel', 'moowoodle'),
                                color: 'red',
                                onClick: () => {
                                    setDeleteOpen(false);
                                    setDeleteId(null);
                                },
                            },
                            {
                                icon: 'delete',
                                text: deleting
                                    ? __('Deleting...', 'moowoodle')
                                    : __('Delete', 'moowoodle'),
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
