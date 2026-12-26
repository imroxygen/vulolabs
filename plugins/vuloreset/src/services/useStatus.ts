/* global vuloresetAppLocalizer */
import axios, { AxiosError } from 'axios';
import { useCallback, useEffect, useState } from 'react';
import { __ } from '@wordpress/i18n';
import { getApiLink } from '@zyra/core';

export interface Settings {
	auto_reset: boolean;
	interval: string;
	custom_hours: number;
	time: string;
	weekday: number;
}

export interface Status {
	settings: Settings;
	copy: {
		created: string;
		tables: number;
		files: number;
		size: string;
	} | null;
	job: { type: 'setup' | 'reset'; percent: number } | null;
	last: {
		type: 'setup' | 'reset';
		trigger: string;
		time: string;
		ok: boolean;
		message: string;
	} | null;
	reset: string;
	next: string;
	next_in: string;
	timezone: string;
	cron_off: boolean;
}

/** Rejects with the server's own message, so the screen can say what went wrong. */
export const request = async (
	endpoint: string,
	data?: unknown
): Promise<Status> => {
	try {
		const response = await axios.request<Status>({
			method: undefined === data ? 'GET' : 'POST',
			url: getApiLink(vuloresetAppLocalizer, endpoint),
			data,
			headers: { 'X-WP-Nonce': vuloresetAppLocalizer.nonce },
		});

		return response.data;
	} catch (error) {
		throw new Error(
			(error as AxiosError<{ message?: string }>).response?.data
				?.message ||
				__(
					'Something went wrong. Reload the page and try again.',
					'vuloreset'
				)
		);
	}
};

/** The plugin's state, and the calls that change it. A running job is driven from here. */
export const useStatus = () => {
	const [status, setStatus] = useState<Status | null>(null);
	const [error, setError] = useState('');

	const send = useCallback(async (endpoint: string, data?: unknown) => {
		try {
			const result = await request(endpoint, data);

			setStatus(result);
			setError('');
			return result;
		} catch (e) {
			setError((e as Error).message);
			return null;
		}
	}, []);

	useEffect(() => {
		send('status');
	}, [send]);

	// Each answer is a new object, which schedules the next slice until the job is gone.
	useEffect(() => {
		if (!status?.job) {
			return;
		}

		const timer = setTimeout(() => send('tick', {}), 800);

		return () => clearTimeout(timer);
	}, [status, send]);

	return { status, error, send };
};

export type StatusProps = ReturnType<typeof useStatus>;
