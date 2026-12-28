declare global {
	/** Localized by FrontendScripts::enqueue(). */
	var vuloresetAppLocalizer: {
		apiUrl: string;
		restUrl: string;
		nonce: string;
		downloadUrl: string;
		version: string;
		active_plugins: string[];
		is_data_populated: boolean;
		active_modules: string[];
	};
}

export {};
