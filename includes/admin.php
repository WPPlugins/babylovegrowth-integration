<?php
if (!defined('ABSPATH')) exit;

add_action('admin_menu', function () {
	add_options_page(__('BabyLoveGrowth Integration', 'babylovegrowth-integration'), __('BabyLoveGrowth Integration', 'babylovegrowth-integration'), 'manage_options', 'babylovegrowth-integration', 'babylovegrowth_integration_settings_page');
});

add_action('admin_init', function () {
	register_setting('babylovegrowth_integration', 'babylovegrowth_api_key', [
		'sanitize_callback' => function ($val) { return sanitize_text_field($val); }
	]);
});

function babylovegrowth_integration_settings_page() {
	if (!current_user_can('manage_options')) return;

	if (isset($_POST['babylovegrowth_generate_key']) && check_admin_referer('babylovegrowth_generate_key_action')) {
		update_option('babylovegrowth_api_key', wp_generate_password(32, false, false));
		echo '<div class="updated"><p>' . esc_html__('New API key generated.', 'babylovegrowth-integration') . '</p></div>';
	}

	$key = get_option('babylovegrowth_api_key', '');
	?>
	<div class="wrap">
		<h1><?php echo esc_html__('BabyLoveGrowth Integration', 'babylovegrowth-integration'); ?></h1>
		<form method="post" action="options.php">
			<?php settings_fields('babylovegrowth_integration'); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="babylovegrowth_api_key"><?php echo esc_html__('API Key', 'babylovegrowth-integration'); ?></label></th>
					<td>
						<input type="text" id="babylovegrowth_api_key" name="babylovegrowth_api_key" value="<?php echo esc_attr($key); ?>" class="regular-text" />
						<p class="description"><?php echo esc_html__('Use this as Bearer token in your BabyLoveGrowth Webhook Integration.', 'babylovegrowth-integration'); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="babylovegrowth_webhook_endpoint"><?php echo esc_html__('Webhook Endpoint', 'babylovegrowth-integration'); ?></label></th>
					<td>
						<input type="text" id="babylovegrowth_webhook_endpoint" value="<?php echo esc_attr( rest_url('babylovegrowth/v1/publish') ); ?>" class="regular-text code" readonly />
						<p class="description"><?php echo esc_html__('Add this URL in BabyLoveGrowth Webhook settings.', 'babylovegrowth-integration'); ?></p>
					</td>
				</tr>
			</table>
			<?php submit_button('Save Changes'); ?>
		</form>
		<form method="post" style="margin-top:12px;">
			<?php wp_nonce_field('babylovegrowth_generate_key_action'); ?>
			<?php submit_button(__('Generate New API Key', 'babylovegrowth-integration'), 'secondary', 'babylovegrowth_generate_key'); ?>
		</form>
	</div>
	<?php
}


