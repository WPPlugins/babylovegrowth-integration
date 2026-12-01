<?php
if (!defined('ABSPATH')) exit;

add_action('admin_menu', function () {
	$icon_url = plugins_url('babylovegrowth-logo.png', dirname(__DIR__) . '/babylovegrowth-integration.php');
	add_menu_page(
		__('BabyLoveGrowth Integration', 'babylovegrowth-integration'),
		__('Babylovegrowth', 'babylovegrowth-integration'),
		'manage_options',
		'babylovegrowth-integration',
		'babylovegrowth_integration_settings_page',
		$icon_url,
		56
	);
	add_submenu_page(
		'babylovegrowth-integration',
		__('Manage', 'babylovegrowth-integration'),
		__('Manage', 'babylovegrowth-integration'),
		'manage_options',
		'babylovegrowth-integration',
		'babylovegrowth_integration_settings_page'
	);
});

// Ensure custom menu icon scales to standard size
add_action('admin_head', function () {
	echo '<style>
	#toplevel_page_babylovegrowth-integration .wp-menu-image img{
		width:20px;height:20px;max-width:20px;max-height:20px;object-fit:contain;
	}
	</style>';
});

add_action('admin_init', function () {
	// The Integration Key is deliberately not registered as a setting. It is not
	// user-editable text any more: it is issued by "Generate New Key" and stored
	// as a fingerprint, so there is nothing for the settings form to save.
	register_setting('babylovegrowth_integration', 'babylovegrowth_category', [
		'sanitize_callback' => function ($val) { return absint($val); }
	]);
	register_setting('babylovegrowth_integration', 'babylovegrowth_author', [
		'sanitize_callback' => function ($val) { return absint($val); }
	]);
	register_setting('babylovegrowth_integration', 'babylovegrowth_tags', [
		'sanitize_callback' => function ($val) {
			if (!is_array($val)) return [];
			return array_map('absint', $val);
		}
	]);
	register_setting('babylovegrowth_integration', 'babylovegrowth_feature_image_enabled', [
		'type' => 'boolean',
		'default' => true,
		'sanitize_callback' => function ($val) { return (bool) $val; }
	]);
	// Only someone allowed to publish custom code can grant it to the plugin.
	register_setting('babylovegrowth_integration', 'babylovegrowth_allow_full_html', [
		'type' => 'boolean',
		'default' => false,
		'sanitize_callback' => function ($val) {
			return $val && current_user_can('unfiltered_html');
		}
	]);
	register_setting('babylovegrowth_integration', 'babylovegrowth_post_status', [
		'type' => 'string',
		'default' => 'publish',
		'sanitize_callback' => function ($val) {
			$val = sanitize_key($val);
			return in_array($val, ['publish', 'draft'], true) ? $val : 'publish';
		}
	]);
});

/**
 * Replace the Integration Key with a freshly generated one.
 *
 * The old key stops working the moment this runs, which is the point: it is the
 * recovery path for a key that has leaked. Publishing stays broken until the new
 * key is pasted into the BabyLoveGrowth dashboard, so the redirect flags the
 * settings page to say so.
 */
add_action('admin_post_babylovegrowth_rotate_key', function () {
	if (!current_user_can('manage_options')) {
		wp_die(
			esc_html__('You are not allowed to change the Integration Key.', 'babylovegrowth-integration'),
			'',
			['response' => 403]
		);
	}
	check_admin_referer('babylovegrowth_rotate_key');

	babylovegrowth_store_new_api_key(babylovegrowth_generate_api_key());
	babylovegrowth_log_event('key_rotated');

	wp_safe_redirect(add_query_arg(
		['page' => 'babylovegrowth-integration', 'blg_key_rotated' => '1'],
		admin_url('admin.php')
	));
	exit;
});

/**
 * Hide the readable key early, once the owner confirms they have copied it.
 */
add_action('admin_post_babylovegrowth_hide_key', function () {
	if (!current_user_can('manage_options')) {
		wp_die(
			esc_html__('You are not allowed to change the Integration Key.', 'babylovegrowth-integration'),
			'',
			['response' => 403]
		);
	}
	check_admin_referer('babylovegrowth_hide_key');

	babylovegrowth_hide_plain_key();

	wp_safe_redirect(add_query_arg(
		['page' => 'babylovegrowth-integration'],
		admin_url('admin.php')
	));
	exit;
});

function babylovegrowth_integration_settings_page() {
	if (!current_user_can('manage_options')) return;

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag set by our own post-rotation redirect.
	$just_rotated = isset($_GET['blg_key_rotated']);

	list($key, $key_state) = babylovegrowth_key_display();
	$selected_category = get_option('babylovegrowth_category', '');
	$selected_author = get_option('babylovegrowth_author', '');
	$selected_tags = get_option('babylovegrowth_tags', []);
	$feature_image_enabled = get_option('babylovegrowth_feature_image_enabled', true);
	$allow_full_html = get_option('babylovegrowth_allow_full_html', false);
	// Grey out the checkbox if this user cannot publish custom code themselves.
	$can_allow_full_html = current_user_can('unfiltered_html');
	// The chosen author decides whether the setting actually does anything.
	$full_html_author_ok = $selected_author
		? user_can((int) $selected_author, 'unfiltered_html')
		: $can_allow_full_html;
	$post_status = get_option('babylovegrowth_post_status', 'publish');
	$categories = get_categories(['hide_empty' => false]);
	$authors = get_users(['role__in' => ['administrator', 'editor', 'author'], 'orderby' => 'display_name', 'order' => 'ASC']);
	$tags = get_tags(['hide_empty' => false]);
	?>
	<div class="wrap blg-wrap">
		<style>
			/* Values below come from the Figma handoff ("Wordpress" frame). */
			.blg-wrap{
				--blg-primary:#F15A2B;
				--blg-primary-600:#D9481C;
				--blg-ink:#1D2327;
				--blg-text:#3C434A;
				--blg-muted:#50575E;
				--blg-input-text:#2C3338;
				--blg-surface:#FFFFFF;
				--blg-surface-alt:#F6F7F7;
				--blg-card-border:#E2E4E7;
				--blg-divider:#DCDCDE;
				--blg-input-border:#8C8F94;
				--blg-button-border:#C3C4C7;
				--blg-link:#2271B1;
				margin-inline-start:0; /* left in LTR, right in RTL: drops only the 2px gap next to the admin menu */
				padding-bottom:24px;
			}
			.blg-wrap .blg-card{display:flex;flex-direction:column;gap:20px;background:var(--blg-surface);border:1px solid var(--blg-card-border);border-radius:14px;padding:24px 26px 28px;box-sizing:border-box}
			.blg-wrap .blg-card > *{margin-top:0;margin-bottom:0}
			/* Two columns: setup on the left (fills), monitoring on the right (470px).
			   Collapses to a single column on narrower screens. */
			.blg-cols{display:flex;gap:20px;align-items:flex-start}
			.blg-cols>.blg-col-main{flex:1 1 0;min-width:0;display:flex;flex-direction:column;gap:20px}
			.blg-cols>.blg-col-side{flex:0 1 470px;min-width:0;display:flex;flex-direction:column;gap:20px}
			.blg-cols>.blg-col-side .blg-card{gap:16px}
			.blg-cols form{margin:0}
			@media (max-width:1100px){
				.blg-cols{display:block}
				.blg-cols>.blg-col-side{margin-top:20px}
			}
			/* Connection status */
			.blg-status{display:flex;align-items:flex-start;gap:10px;background:var(--blg-surface);border:1px solid var(--blg-card-border);border-radius:12px;padding:14px 18px;margin:10px 0 16px;font-size:14px;line-height:21px;color:var(--blg-text)}
			.blg-status strong{font-weight:700}
			.blg-status .blg-status-dot{width:8px;height:8px;border-radius:999px;flex:none;margin-top:6.5px;background:var(--blg-text)}
			.blg-status-ok{border-color:#B9E0CF;background:#F3FAF6}
			.blg-status-ok .blg-status-dot{background:#00A32A}
			.blg-status-bad{border-color:#F3C6C2;background:#FCF0F1}
			.blg-status-bad .blg-status-dot{background:#D63638}
			.blg-wrap > .notice{margin:0 0 16px}
			/* Section headers: title, 12px gap, divider */
			.blg-wrap .blg-section-header{margin:0;padding:0 0 12px;border-bottom:1px solid var(--blg-divider);font-size:21px;line-height:28px;font-weight:700;color:var(--blg-ink)}
			.blg-section-note{font-size:13px;line-height:21px;color:var(--blg-muted)}
			/* Fields */
			.blg-field{display:flex;flex-direction:column;align-items:flex-start;gap:8px}
			.blg-field > *{margin:0}
			.blg-field-key{gap:10px;align-items:stretch}
			.blg-label{display:block;font-weight:600;font-size:14px;line-height:21px;color:var(--blg-ink)}
			.blg-desc{margin:0;color:var(--blg-muted);font-size:13px;line-height:20px}
			.blg-wrap .blg-input{width:100%;max-width:420px;min-height:0;height:auto;margin:0;padding:11px 12px;border:1px solid var(--blg-input-border);border-radius:4px;background-color:var(--blg-surface);font-size:15px;line-height:23px;color:var(--blg-ink);box-sizing:border-box;box-shadow:none}
			.blg-wrap select.blg-input{padding-right:40px;background-position:right 12px top 50%;background-size:16px 16px}
			.blg-input-group{display:flex;gap:10px;align-items:center}
			.blg-wrap .blg-input-group .blg-input{flex:1;max-width:none;padding:11px 14px;background-color:var(--blg-surface-alt);color:var(--blg-input-text)}
			.blg-wrap .blg-copy.button{flex:none;min-height:0;margin:0;padding:11px 18px;border-radius:6px;background:var(--blg-surface);border:1px solid var(--blg-button-border);color:var(--blg-ink);font-size:14px;line-height:21px;font-weight:500;cursor:pointer}
			.blg-wrap .blg-copy.button:hover,.blg-wrap .blg-copy.button:focus{background:var(--blg-surface-alt);border-color:var(--blg-input-border);color:var(--blg-ink)}
			.blg-inline-form{display:inline;margin:0}
			.blg-wrap .blg-link-button.button-link{font-size:13px;line-height:21px;font-weight:500;color:var(--blg-link);text-decoration:underline;vertical-align:baseline}
			.blg-wrap .blg-link-button.button-link:hover{color:#135E96}
			.blg-warn{margin:0;font-size:13px;line-height:20px;color:#7A3A00;background:#FCF9E8;border-left:4px solid #DBA617;padding:8px 12px;border-radius:4px}
			/* "Lost your key" box */
			.blg-rotate{display:flex;align-items:center;justify-content:space-between;gap:16px;background:var(--blg-surface-alt);border-radius:8px;padding:14px 16px}
			.blg-rotate-text-wrap{display:flex;flex-direction:column;gap:2px}
			.blg-rotate-title{margin:0;font-size:14px;line-height:21px;font-weight:500;color:var(--blg-ink)}
			.blg-rotate-text{margin:0;font-size:13px;line-height:20px;color:var(--blg-muted)}
			.blg-rotate form{margin:0;flex:none}
			.blg-wrap .blg-rotate .button{min-height:0;margin:0;padding:9px 14px;border-radius:4px;background:var(--blg-surface);border:1px solid var(--blg-link);color:var(--blg-link);font-size:14px;line-height:21px;font-weight:500;white-space:nowrap}
			.blg-wrap .blg-rotate .button:hover,.blg-wrap .blg-rotate .button:focus{background:#F0F6FC;border-color:#135E96;color:#135E96}
			/* Tag checkboxes */
			.blg-checks{display:flex;flex-wrap:wrap;gap:8px 20px}
			.blg-checks label{display:flex;align-items:center;gap:10px;font-size:14px;line-height:21px;color:var(--blg-ink)}
			.blg-field-check{gap:6px}
			.blg-check-label{display:flex;align-items:center;gap:10px;font-size:14px;line-height:21px;color:var(--blg-ink)}
			.blg-wrap .blg-field input[type=checkbox]{width:16px;height:16px;min-width:16px;margin:0;border-radius:3px}
			.blg-wrap .blg-field input[type=checkbox]:not(:checked){background:var(--blg-surface);border-color:var(--blg-input-border)}
			.blg-wrap .blg-field input[type=checkbox]:checked{background:var(--blg-link);border-color:var(--blg-link)}
			/* WordPress enlarges the checkmark on phones; keep it sized to the 16px box. */
			.blg-wrap .blg-field input[type=checkbox]:checked::before{width:21px;height:21px;margin:-3px 0 0 -4px}
			/* Save button: 8px above it on top of the 20px card gap */
			.blg-actions{padding-top:8px}
			.blg-actions p.submit{margin:0;padding:0}
			.blg-wrap .blg-actions .button-primary{min-height:0;margin:0;padding:14px 24px;border-radius:999px;font-size:15px;line-height:23px;font-weight:600;background:var(--blg-primary);border:0;color:#fff}
			.blg-wrap .blg-actions .button-primary:hover,.blg-wrap .blg-actions .button-primary:focus{background:var(--blg-primary-600);color:#fff}
			.blg-wrap .blg-actions .button-primary:focus{box-shadow:0 0 0 1px #fff,0 0 0 3px var(--blg-primary)}
			/* Tutorial embed */
			.blg-video-card .blg-card-title{margin:0;font-size:17px;line-height:26px;font-weight:600;color:var(--blg-ink)}
			.blg-video{width:100%;aspect-ratio:416/270;border-radius:10px;overflow:hidden;background:#1E1E1E}
			.blg-video iframe{width:100%;height:100%;display:block;border:0}
			/* Activity log — compact two-line entries so it fits the side column.
			   Scrolls internally so a busy log never stretches the page. */
			.blg-log{display:flex;flex-direction:column;max-height:420px;overflow-y:auto;overscroll-behavior:contain;padding-right:6px}
			.blg-log-item{padding:9px 0 9px 10px;border-bottom:1px solid var(--blg-divider);border-left:2px solid transparent}
			.blg-log-item:last-child{border-bottom:0}
			.blg-log-item.blg-log-bad{border-left-color:#D63638;background:#FCF0F1}
			.blg-log-top{display:flex;justify-content:space-between;gap:10px;font-size:13px;line-height:20px}
			.blg-log-what{font-weight:600;color:var(--blg-ink)}
			.blg-log-item.blg-log-bad .blg-log-what{color:#B32D2E}
			.blg-log-when{color:var(--blg-muted);white-space:nowrap;font-variant-numeric:tabular-nums}
			.blg-log-sub{font-size:12px;line-height:18px;margin-top:2px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
			.blg-log-hint{color:var(--blg-muted)}
			.blg-log-empty{margin:0;color:var(--blg-ink);font-size:14px;line-height:21px}
			/* Phones (390px frame): 12px page margin, tighter cards, full-width selects,
			   and the "Lost your key" button drops under its text. */
			@media (max-width:782px){
				.blg-wrap .blg-card{padding:20px 18px 22px}
				.blg-wrap .blg-section-header{font-size:18px;line-height:24px}
				.blg-rotate{flex-direction:column;align-items:flex-start;gap:8px}
				.blg-wrap .blg-input{max-width:none}
			}
		</style>

		<h1 class="screen-reader-text"><?php echo esc_html__('BabyLoveGrowth Integration', 'babylovegrowth-integration'); ?></h1>
		<hr class="wp-header-end" />

		<?php $status = babylovegrowth_connection_status(); ?>
		<div class="blg-status blg-status-<?php echo esc_attr($status['state']); ?>">
			<span class="blg-status-dot" aria-hidden="true"></span>
			<span>
				<strong><?php echo esc_html($status['title']); ?></strong>
				<?php
				$status_detail = esc_html($status['detail']);
				if (!empty($status['link'])) {
					// str_replace rather than sprintf: a stray % in a translation must not break the page.
					$status_detail = str_replace(
						'%s',
						'<a href="' . esc_url('https://www.babylovegrowth.ai/dashboard/settings/integrations') . '" target="_blank" rel="noopener noreferrer">' . esc_html__('BabyLoveGrowth', 'babylovegrowth-integration') . '</a>',
						$status_detail
					);
				}
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Detail is escaped above; the only markup added is the link built here.
				echo $status_detail;
				?>
			</span>
		</div>

		<?php if ($just_rotated) : ?>
			<div class="notice notice-success">
				<p><?php echo esc_html__('A new key has been made. The old key stopped working right away — copy the new key below into BabyLoveGrowth to start publishing again.', 'babylovegrowth-integration'); ?></p>
			</div>
		<?php endif; ?>

		<div class="blg-cols">
		<div class="blg-col-main">

		<!-- Step 1: Copy the key into BabyLoveGrowth -->
		<div class="blg-card">
			<h2 class="blg-section-header"><?php echo esc_html__('Step 1: Copy your key', 'babylovegrowth-integration'); ?></h2>

			<div class="blg-field blg-field-key">
				<label for="babylovegrowth_api_key" class="blg-label"><?php echo esc_html__('Your key', 'babylovegrowth-integration'); ?></label>
				<div class="blg-input-group">
					<input type="text" id="babylovegrowth_api_key" value="<?php echo esc_attr($key); ?>" class="blg-input" readonly />
					<?php if ($key_state !== 'hidden' && $key_state !== 'missing') : ?>
						<button type="button" class="button blg-copy" data-copy-target="#babylovegrowth_api_key"><?php echo esc_html__('Copy', 'babylovegrowth-integration'); ?></button>
					<?php endif; ?>
				</div>

				<?php if ($key_state === 'pickup') : ?>
					<div class="blg-desc">
						<?php echo esc_html__('Once hidden, the key can\'t be shown again.', 'babylovegrowth-integration'); ?>
						<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="blg-inline-form">
							<input type="hidden" name="action" value="babylovegrowth_hide_key" />
							<?php wp_nonce_field('babylovegrowth_hide_key'); ?>
							<button type="submit" class="button-link blg-link-button"><?php echo esc_html__('I saved it, hide key', 'babylovegrowth-integration'); ?></button>
						</form>
					</div>
				<?php elseif ($key_state === 'hidden') : ?>
					<p class="blg-desc"><?php echo esc_html__('Hidden for your security. It can\'t be shown again.', 'babylovegrowth-integration'); ?></p>
				<?php elseif ($key_state === 'legacy') : ?>
					<p class="blg-warn"><?php echo esc_html__('This key was made by an older version of the plugin and is stored in readable form. Make a new key to store it securely, so a copy of your database no longer reveals a working key.', 'babylovegrowth-integration'); ?></p>
				<?php else : ?>
					<p class="blg-desc"><?php echo esc_html__('No key yet. Make one below to connect this site.', 'babylovegrowth-integration'); ?></p>
				<?php endif; ?>
			</div>

			<div class="blg-rotate">
				<div class="blg-rotate-text-wrap">
					<p class="blg-rotate-title"><?php echo esc_html__('Think someone else has your key?', 'babylovegrowth-integration'); ?></p>
					<p class="blg-rotate-text"><?php echo esc_html__('Make a new one. The old key stops working right away.', 'babylovegrowth-integration'); ?></p>
				</div>
				<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" onsubmit="return confirm(<?php echo esc_attr(wp_json_encode(__('Make a new key? The current key stops working right away, and publishing stays paused until you paste the new key into BabyLoveGrowth.', 'babylovegrowth-integration'))); ?>);">
					<input type="hidden" name="action" value="babylovegrowth_rotate_key" />
					<?php wp_nonce_field('babylovegrowth_rotate_key'); ?>
					<button type="submit" class="button"><?php echo esc_html__('Make a new key', 'babylovegrowth-integration'); ?></button>
				</form>
			</div>
		</div>

		<!-- Step 2: Configure in WordPress -->
		<form method="post" action="options.php">
			<?php settings_fields('babylovegrowth_integration'); ?>
			<div class="blg-card">
				<h2 class="blg-section-header"><?php echo esc_html__('Step 2: Choose how articles are published', 'babylovegrowth-integration'); ?></h2>

				<div class="blg-field">
					<label for="babylovegrowth_post_status" class="blg-label"><?php echo esc_html__('When an article arrives', 'babylovegrowth-integration'); ?></label>
					<select id="babylovegrowth_post_status" name="babylovegrowth_post_status" class="blg-input">
						<option value="publish" <?php selected($post_status, 'publish'); ?>><?php echo esc_html__('Publish immediately', 'babylovegrowth-integration'); ?></option>
						<option value="draft" <?php selected($post_status, 'draft'); ?>><?php echo esc_html__('Save as draft (review before publishing)', 'babylovegrowth-integration'); ?></option>
					</select>
					<p class="blg-desc"><?php echo esc_html__('Publish it right away, or save it as a draft so you can review it first.', 'babylovegrowth-integration'); ?></p>
				</div>

				<div class="blg-field">
					<label for="babylovegrowth_category" class="blg-label"><?php echo esc_html__('Category', 'babylovegrowth-integration'); ?></label>
					<select id="babylovegrowth_category" name="babylovegrowth_category" class="blg-input">
						<option value=""><?php echo esc_html__('— Select Category —', 'babylovegrowth-integration'); ?></option>
						<?php foreach ($categories as $category) : ?>
							<option value="<?php echo esc_attr($category->term_id); ?>" <?php selected($selected_category, $category->term_id); ?>>
								<?php echo esc_html($category->name); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="blg-desc"><?php echo esc_html__('Every BabyLoveGrowth article goes into this category.', 'babylovegrowth-integration'); ?></p>
				</div>

				<div class="blg-field">
					<label for="babylovegrowth_author" class="blg-label"><?php echo esc_html__('Author', 'babylovegrowth-integration'); ?></label>
					<select id="babylovegrowth_author" name="babylovegrowth_author" class="blg-input">
						<option value=""><?php echo esc_html__('— Select Author —', 'babylovegrowth-integration'); ?></option>
						<?php foreach ($authors as $author) : ?>
							<option value="<?php echo esc_attr($author->ID); ?>" <?php selected($selected_author, $author->ID); ?>>
								<?php echo esc_html($author->display_name); ?>
							</option>
						<?php endforeach; ?>
					</select>
					<p class="blg-desc"><?php echo esc_html__('If you leave it empty, we use your site\'s first admin.', 'babylovegrowth-integration'); ?></p>
				</div>

				<div class="blg-field">
					<span class="blg-label"><?php echo esc_html__('Tags', 'babylovegrowth-integration'); ?></span>
					<?php if (empty($tags)) : ?>
						<p class="blg-desc"><?php echo esc_html__('No tags on this site yet.', 'babylovegrowth-integration'); ?></p>
					<?php else : ?>
						<div class="blg-checks">
							<?php foreach ($tags as $tag) : ?>
								<label>
									<input type="checkbox" name="babylovegrowth_tags[]" value="<?php echo esc_attr($tag->term_id); ?>" <?php checked(in_array($tag->term_id, (array) $selected_tags)); ?> />
									<?php echo esc_html($tag->name); ?>
								</label>
							<?php endforeach; ?>
						</div>
						<p class="blg-desc"><?php echo esc_html__('Every BabyLoveGrowth article gets these tags.', 'babylovegrowth-integration'); ?></p>
					<?php endif; ?>
				</div>

				<div class="blg-field blg-field-check">
					<label class="blg-check-label">
						<input type="checkbox" id="babylovegrowth_feature_image_enabled" name="babylovegrowth_feature_image_enabled" value="1" <?php checked($feature_image_enabled, true); ?> />
						<?php echo esc_html__('Don\'t repeat the title and image in the article', 'babylovegrowth-integration'); ?>
					</label>
					<p class="blg-desc"><?php echo esc_html__('Your theme already shows them at the top.', 'babylovegrowth-integration'); ?></p>
				</div>

				<div class="blg-field blg-field-check">
					<label class="blg-check-label">
						<input type="checkbox" id="babylovegrowth_allow_full_html" name="babylovegrowth_allow_full_html" value="1" <?php checked($allow_full_html, true); ?> <?php disabled(!$can_allow_full_html); ?> />
						<?php echo esc_html__('Allow forms, quizzes and custom styling', 'babylovegrowth-integration'); ?>
					</label>
					<p class="blg-desc"><?php echo esc_html__('Without this, WordPress removes forms, quizzes and booking widgets.', 'babylovegrowth-integration'); ?></p>
					<?php if (!$can_allow_full_html) : ?>
						<p class="blg-warn"><?php echo esc_html__('Your site does not allow custom code, so this cannot be turned on. Your host or site administrator can tell you why.', 'babylovegrowth-integration'); ?></p>
					<?php elseif ($allow_full_html && !$full_html_author_ok) : ?>
						<p class="blg-warn"><?php echo esc_html__('The author chosen above is not allowed to publish custom code, so forms and quizzes will still be removed. Pick an administrator or editor instead.', 'babylovegrowth-integration'); ?></p>
					<?php elseif ($allow_full_html) : ?>
						<p class="blg-warn"><?php echo esc_html__('While this is on, anyone with your key can run code on your site. If it ever leaks, make a new key straight away.', 'babylovegrowth-integration'); ?></p>
					<?php endif; ?>
				</div>

				<div class="blg-actions">
					<?php submit_button(__('Save settings', 'babylovegrowth-integration'), 'primary', 'submit', false); ?>
				</div>
			</div>

		</form>

		</div><!-- /.blg-col-main -->

		<div class="blg-col-side">

		<!-- Activity log -->
		<div class="blg-card">
			<h2 class="blg-section-header"><?php echo esc_html__('Recent activity', 'babylovegrowth-integration'); ?></h2>
			<p class="blg-section-note"><?php echo esc_html__('Every article BabyLoveGrowth sends shows up here.', 'babylovegrowth-integration'); ?></p>

			<?php $log_entries = babylovegrowth_get_log(); ?>
			<?php if (empty($log_entries)) : ?>
				<p class="blg-log-empty"><?php echo esc_html__('Nothing yet.', 'babylovegrowth-integration'); ?></p>
			<?php else : ?>
				<p class="blg-desc">
					<?php
					// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Format string and both numeric arguments are escaped individually.
					printf(
						/* translators: 1: number of entries shown, 2: maximum number kept. */
						esc_html__('Showing %1$s of the last %2$s requests. Older entries are discarded automatically.', 'babylovegrowth-integration'),
						esc_html(number_format_i18n(count($log_entries))),
						esc_html(number_format_i18n(BABYLOVEGROWTH_LOG_MAX))
					);
					?>
				</p>
				<div class="blg-log">
					<?php foreach ($log_entries as $entry) : ?>
						<?php
						$is_bad = babylovegrowth_log_result_is_rejection($entry['result']);
						$hint = babylovegrowth_log_result_hint($entry['result']);
						$ts = babylovegrowth_log_entry_timestamp($entry);
						// The post may have been deleted since; fall back to plain text.
						$edit_link = !empty($entry['post_id']) ? get_edit_post_link($entry['post_id']) : '';
						$label = $entry['slug'] ?: ($entry['post_id'] ? '#' . $entry['post_id'] : '');
						// The exact time stays available on hover; the relative time is what reads.
						$exact = $entry['time'] . ' UTC';
						?>
						<div class="blg-log-item <?php echo $is_bad ? 'blg-log-bad' : ''; ?>" title="<?php echo esc_attr($exact); ?>">
							<div class="blg-log-top">
								<span class="blg-log-what">
									<?php
									$result_label = babylovegrowth_log_result_label($entry['result']);
									if (!empty($entry['count']) && (int) $entry['count'] > 1) {
										$result_label = sprintf(
											/* translators: 1: what happened, 2: how many times in a row. */
											__('%1$s × %2$s', 'babylovegrowth-integration'),
											$result_label,
											number_format_i18n((int) $entry['count'])
										);
									}
									echo esc_html($result_label);
									?>
								</span>
								<span class="blg-log-when"><?php echo esc_html($ts ? babylovegrowth_relative_time($ts) : $entry['time']); ?></span>
							</div>
							<?php if ($label) : ?>
								<div class="blg-log-sub">
									<?php if ($edit_link) : ?>
										<a href="<?php echo esc_url($edit_link); ?>"><?php echo esc_html($label); ?></a>
									<?php else : ?>
										<?php echo esc_html($label); ?>
									<?php endif; ?>
								</div>
							<?php elseif ($hint) : ?>
								<div class="blg-log-sub blg-log-hint"><?php echo esc_html($hint); ?></div>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
				<p class="blg-desc"><?php echo esc_html__('Hover any entry for the exact time.', 'babylovegrowth-integration'); ?></p>
			<?php endif; ?>
		</div>

		<div class="blg-card blg-video-card">
			<p class="blg-card-title"><?php echo esc_html__('How to connect', 'babylovegrowth-integration'); ?></p>
			<div class="blg-video">
				<iframe src="https://www.youtube.com/embed/wJvd3bEg3JI" title="<?php echo esc_attr__('BabyLoveGrowth Integration Tutorial', 'babylovegrowth-integration'); ?>" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share" allowfullscreen loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>
			</div>
		</div>

		</div><!-- /.blg-col-side -->
		</div><!-- /.blg-cols -->

		
		<script>
			(function(){
				function copyText(selector){
					try{
						var el = document.querySelector(selector);
						if(!el){return false;}
						var val = (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') ? el.value : (el.textContent || '');
						if(navigator.clipboard && navigator.clipboard.writeText){
							navigator.clipboard.writeText(val);
							return true;
						}
						// Fallback
						var t = document.createElement('textarea');
						t.value = val;
						t.setAttribute('readonly','');
						t.style.position='absolute';
						t.style.left='-9999px';
						document.body.appendChild(t);
						t.select();
						var ok = document.execCommand('copy');
						document.body.removeChild(t);
						return ok;
					}catch(e){ return false; }
				}
				function onCopyButtonClick(btn){
					var sel = btn.getAttribute('data-copy-target');
					var ok = copyText(sel);
					var old = btn.textContent;
					if(ok){
						btn.textContent = <?php echo wp_json_encode(esc_html__('Copied!', 'babylovegrowth-integration')); ?>;
						setTimeout(function(){ btn.textContent = old; }, 1200);
					}
				}
				document.addEventListener('click', function(e){
					var btn = e.target && e.target.closest ? e.target.closest('.blg-copy') : null;
					if(btn){ e.preventDefault(); onCopyButtonClick(btn); }
				}, false);
			})();
		</script>
	</div>
	<?php
}


