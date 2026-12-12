
/* global appLocalizer */
import React, { useCallback, useState } from 'react';
import axios from 'axios';
import { __ } from '@wordpress/i18n';
import { getApiLink, getApiResponse } from '@zyra/core';
import type { QueryProps } from '@zyra/core';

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
} from '@zyra/components';

import { TableCard } from '@zyra/table';

type WebhookStatus = 'active' | 'inactive';

interface Webhook {
    id: number;
    name: string;
    delivery_url: string;
    topic: string;
    status: WebhookStatus;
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
    topics: string[];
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
    topics: [],
    status: 'active',
    secret: '',
};

const WebhooksPanel: React.FC = () => {
    const [webhooks, setWebhooks] = useState<Webhook[]>([]);
    const [isLoading, setIsLoading] = useState(false);
    const [submitting, setSubmitting] = useState(false);
    const [deleting, setDeleting] = useState(false);

    const [modalOpen, setModalOpen] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);

    const [editId, setEditId] = useState<number | null>(null);
    const [deleteId, setDeleteId] = useState<number | null>(null);

    const [formData, setFormData] = useState<WebhookForm>(emptyForm);
    const [error, setError] = useState<string | null>(null);
    const [validationErrors, setValidationErrors] = useState<
        Record<string, string>
    >({});

    const [createdSecret, setCreatedSecret] = useState<string | null>(null);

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
    const doRefreshTableData = useCallback(
        async (_query: QueryProps) => {
            setIsLoading(true);
            setError(null);

            try {
                const response = await getApiResponse<Webhook[]>(
                    endpoint,
                    {
                        headers: requestHeaders,
                    }
                );

                if (response !== null) {
                    setWebhooks(response);
                } else {
                    setWebhooks([]);
                    setError(
                        __('Failed to load webhooks.', 'moowoodle')
                    );
                }
            } catch (err) {
                console.error('Failed to load webhooks:', err);
                setWebhooks([]);
                setError(__('Unable to load webhooks.', 'moowoodle'));
            } finally {
                setIsLoading(false);
            }
        },
        [endpoint]
    );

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
    const handleChange = (
        name: keyof WebhookForm,
        value: string | string[]
    ) => {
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
            errors.delivery_url = __(
                'Delivery URL is required.',
                'moowoodle'
            );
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
            errors.topics = __(
                'No webhook events are currently available.',
                'moowoodle'
            );
        } else if (!formData.topics.length) {
            errors.topics = __(
                'Select at least one event.',
                'moowoodle'
            );
        } else if (editId && formData.topics.length !== 1) {
            errors.topics = __(
                'Select exactly one event when editing a webhook subscription.',
                'moowoodle'
            );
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
            topics: webhook.topic ? [webhook.topic] : [],
            status: webhook.status || 'active',
            secret: '',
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

        // Creation accepts multiple topics; updating one row accepts one topic.
        const payload = editId
            ? { ...commonPayload, topic: formData.topics[0] }
            : { ...commonPayload, topics: formData.topics };
        try {
            const response = await axios.post<WebhookResponse>(
                url,
                payload,
                { headers: requestHeaders }
            );

            if (!editId && response.data?.secret) {
                setCreatedSecret(response.data.secret);
            }

            handleCloseForm();
            await doRefreshTableData({} as QueryProps);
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

            await doRefreshTableData({} as QueryProps);
        } catch (err) {
            console.error('Failed to update webhook status:', err);

            setError(
                __('Unable to update webhook status.', 'moowoodle')
            );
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

            await doRefreshTableData({} as QueryProps);
        } catch (err) {
            console.error('Failed to delete webhook:', err);

            setError(
                __('Unable to delete webhook.', 'moowoodle')
            );
        } finally {
            setDeleting(false);
        }
    };

    /**
     * Table headers.
     * Uses the automatic key-based field mapping supported by TableCard.
     */
    const headers = {
        webhook_name: {
            label: __('Webhook', 'moowoodle'),
            width: '50%',
            title: 'name',
            avatar: {
                iconClass: 'webhook',
            },
            badges: [
                {
                    key: 'status',
                    label: {
                        active: __('Active', 'moowoodle'),
                        inactive: __('Inactive', 'moowoodle'),
                    },
                    className: {
                        active: 'green',
                        inactive: 'gray',
                    },
                },
            ],
            descriptions: [
                {
                    label: __('Delivery URL', 'moowoodle'),
                    key: 'delivery_url',
                },
                {
                    label: __('Topics', 'moowoodle'),
                    key: 'topic',
                },
            ],
        },
        created_at: {
            label: __('Created', 'moowoodle'),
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
                    onClick: (row: Webhook) =>
                        handleToggleWebhookStatus(row),
                },
                {
                    label: __('Delete Webhook', 'moowoodle'),
                    icon: 'trash',
                    onClick: (row: Webhook) =>
                        handleDeleteWebhook(row),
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
                            setCreatedSecret(null);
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
                        'Configure the destination URL and choose which events should trigger webhook deliveries.',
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
                            name="name"
                            value={formData.name}
                            onChange={(value) =>
                                handleChange('name', value as string)
                            }
                            msg={{
                                type: 'error',
                                message: validationErrors.name,
                            }}
                        />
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
                            name="delivery_url"
                            value={formData.delivery_url}
                            onChange={(value) =>
                                handleChange('delivery_url', value as string)
                            }
                            msg={{
                                type: 'error',
                                message: validationErrors.delivery_url,
                            }}
                        />
                    </FormGroupComponent>

                    <FormGroupComponent
                        label={__('Events', 'moowoodle')}
                        desc={__(
                            'Choose the events this endpoint should listen for.',
                            'moowoodle'
                        )}
                        htmlFor="webhook-topics"
                    >
                        <SelectInput
                            name="topics"
                            type="multi-select"
                            options={topicOptions}
                            value={formData.topics}
                            onChange={(value) =>
                                handleChange(
                                    'topics',
                                    Array.isArray(value)
                                        ? value.map(String)
                                        : []
                                )
                            }
                            msg={{
                                type: 'error',
                                message: validationErrors.topics,
                            }}
                        />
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
                            onChange={(value) =>
                                handleChange('secret', value as string)
                            }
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
                            onChange={(value: string) =>
                                handleChange(
                                    'status',
                                    value as WebhookStatus
                                )
                            }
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

            {/* Newly generated secret */}
            {createdSecret && (
                <ContainerComponent general>
                    <ColumnComponent>
                        <div className="notice notice-success">
                            <p>
                                <strong>
                                    {__(
                                        'Webhook created successfully.',
                                        'moowoodle'
                                    )}
                                </strong>
                            </p>

                            <p>
                                {__(
                                    'Copy and store this signing secret securely. It will not be shown again.',
                                    'moowoodle'
                                )}
                            </p>

                            <code>{createdSecret}</code>

                            <ButtonInput
                                buttons={[
                                    {
                                        icon: 'copy',
                                        text: __('Copy Secret', 'moowoodle'),
                                        onClick: () => {
                                            navigator.clipboard.writeText(
                                                createdSecret
                                            );
                                        },
                                    },
                                    {
                                        icon: 'close',
                                        text: __('Dismiss', 'moowoodle'),
                                        onClick: () =>
                                            setCreatedSecret(null),
                                    },
                                ]}
                            />
                        </div>
                    </ColumnComponent>
                </ContainerComponent>
            )}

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
                        rows={webhooks}
                        totalRows={webhooks.length}
                        isLoading={isLoading}
                        onQueryUpdate={doRefreshTableData}
                    />
                </ColumnComponent>
            </ContainerComponent>
        </>
    );
};

export default WebhooksPanel;