export {};

declare global {
	interface AppLocalizer {
		apiUrl: string;
		restUrl: string;
		nonce: string;
		shop_url: string;
		video_url: string;
		tab_name: string;
		is_data_populated: boolean;
		account_menu: any;
		admin_settings: any; // Use a more specific type if possible
		wc_email_url: string;
		moodle_site_url: string;
		wp_user_roles: any;
		md_user_roles: any;
		pro_settings_list: any;
		free_version: any;
		chat_url: any;
		pro_data: any;
		products_link: any;
		/** The logged-in admin's first name (or display name), for the dashboard greeting. */
		user_first_name?: string;
		/** VuloMail's install state for the Email Customizer settings tab. */
		vulomail: VuloMailAdminData;
	}

	interface VuloMailAdminData {
		installed: boolean;
		plugin_url: string;
		available: boolean;
		edit_url: string;
		/** VuloMail template name, e.g. `moowoodle/new-enrollment`. */
		template_name: string;
		/** This plugin's own default subject/content -- the fallback preview while VuloMail isn't active. */
		subject: string;
		content: string;
	}

	interface CourseMyAcc {
		apiUrl: string;
		restUrl: string;
		nonce: string;
	}

	declare module '*.png';
	declare module '*.jpg';
	declare module '*.jpeg';

	var moowoodleAppLocalizer: AppLocalizer;
	var courseMyAcc: CourseMyAcc;
}
