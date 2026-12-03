<?php
/**
 * Plugin Name: DossierFunctions
 * Plugin URI: https://github.com/projectestac/dossier
 * Description: A plugin to include specific functions which affects to Dossier only
 * Version: 1.1
 * Author: Àrea TAC - Departament d'Ensenyament de Catalunya
 */

const NUM_ALLOWED_BLOGS_PER_USER = 1;

load_muplugin_textdomain('dossier-functions', '/i18n');

/**
 * Remove WordPress logo from Toolbar
 *
 * @param $wp_admin_bar
 */
function remove_wp_logo($wp_admin_bar): void
{
    $wp_admin_bar->remove_node('wp-logo');
}

add_action('admin_bar_menu', 'remove_wp_logo', 999);

/**
 * The links of the menus to the login page (like "Entra" in the menu of the main site) become links to log out when
 * the user is already logged in.
 *
 * @param array $items Items of the menu (WP_Post objects with the properties of nav menu items).
 * @return array
 */
function dossier_nav_menu_login_to_logout($items): array
{
    if (!is_user_logged_in()) {
        return $items;
    }

    foreach ($items as $item) {
        if ('wp-login.php' === basename((string)wp_parse_url($item->url, PHP_URL_PATH))) {
            $item->title = __('Log Out');
            $item->url = wp_logout_url(home_url('/'));
        }
    }

    return $items;
}

add_filter('wp_nav_menu_objects', 'dossier_nav_menu_login_to_logout');

/**
 * Customizes the sign-up of blogs through hooks, so that wp-signup.php remains the one of WordPress:
 *  - The address of the blog is the username and the title is the name of the user.
 *  - The terms of use must be accepted.
 *  - The new blog is a copy of the template blog DOSSIER_MASTER_BLOG, made by the plugin XTEC Site Cloner.
 *  - The privacy of Dossier (xtec_blog_public) and the visibility chosen by the user are kept in the new blog.
 *
 * The hooks are added only in wp-signup.php, which is the only page that fires before_signup_header.
 *
 * @author Toni Ginard
 */
function dossier_signup_init(): void
{
    add_filter('gettext', 'dossier_signup_gettext', 10, 3);
    add_filter('signup_another_blog_init', 'dossier_signup_another_blog_init');
    add_filter('get_blogs_of_user', 'dossier_signup_blogs_of_user');
    add_filter('wpmu_validate_blog_signup', 'dossier_validate_blog_signup', 20);
    add_filter('xtec_site_cloner_template', 'dossier_signup_template');
    // After XTEC Site Cloner (50), which gives the new blog the options and the visibility of the template
    add_action('wp_initialize_site', 'dossier_signup_initialize_site', 60);
}

add_action('before_signup_header', 'dossier_signup_init');

/**
 * Whether the request is the submission of the form to create a blog.
 *
 * @return bool
 */
function dossier_is_blog_signup_submission(): bool
{
    return isset($_POST['stage']) && ('gimmeanotherblog' === $_POST['stage']);
}

/**
 * Replaces the texts of wp-signup.php that don't fit Dossier.
 *
 * @param string $translation Translated text.
 * @param string $text Text to translate.
 * @param string $domain Text domain.
 * @return string
 */
function dossier_signup_gettext($translation, $text, $domain): string
{
    if ('default' !== $domain) {
        return $translation;
    }

    return match ($text) {
        'Get <em>another</em> %s site in seconds' => __('Get your PLE blog', 'dossier-functions'),
        'Welcome back, %s. By filling out the form below, you can <strong>add another site to your account</strong>. There is no limit to the number of sites you can have, so create to your heart&#8217;s content, but write responsibly!' => __('Welcome %s. By filling out the form below, you can create your PLE blog.', 'dossier-functions'),
        'If you are not going to use a great site domain, leave it for a new user. Now have at it!', 'Registration has been disabled.' => '',
        'Privacy:' => __('Visibility:', 'dossier-functions'),
        'Create Site' => __('Create Site', 'dossier-functions'),
        default => $translation,
    };

}

/**
 * Fills the form with the address and the title of the blog of the user. In the first load of the form, it also shows
 * if the username can't be the address of a blog.
 *
 * @param array $signup_defaults Values of the form: blogname, blog_title and errors.
 * @return array
 */
function dossier_signup_another_blog_init($signup_defaults): array
{
    $user = wp_get_current_user();
    $blog_title = trim($user->user_firstname . ' ' . $user->user_lastname);

    $signup_defaults['blogname'] = $user->user_login;
    $signup_defaults['blog_title'] = ('' !== $blog_title) ? $blog_title : $user->display_name;

    if (!dossier_is_blog_signup_submission() && !$signup_defaults['errors']->has_errors()) {
        // The nonce is checked only when the form is submitted
        $nonce_check = remove_filter('wpmu_validate_blog_signup', 'signup_nonce_check');
        $result = wpmu_validate_blog_signup($signup_defaults['blogname'], $signup_defaults['blog_title'], $user);
        if ($nonce_check) {
            add_filter('wpmu_validate_blog_signup', 'signup_nonce_check');
        }
        $signup_defaults['errors'] = $result['errors'];
    }

    return $signup_defaults;
}

/**
 * Leaves the main site out of the list of the blogs of the user shown in wp-signup.php, because all the users are
 * members of it. dossier_one_blog_only() is not affected: it looks for the blog of the user.
 *
 * @param array $sites Blogs of the user, indexed by their ID.
 * @return array
 */
function dossier_signup_blogs_of_user($sites): array
{
    unset($sites[get_main_site_id()]);
    return $sites;
}

/**
 * Validates the form to create a blog: the address must be the username and the terms of use must be accepted.
 *
 * @param array $result Result of wpmu_validate_blog_signup().
 * @return array
 */
function dossier_validate_blog_signup($result): array
{
    if (!dossier_is_blog_signup_submission()) {
        return $result;
    }

    if (strtolower($result['blogname']) !== strtolower(wp_get_current_user()->user_login)) {
        $result['errors']->add('blogname', __('The address of the blog must be your username.', 'dossier-functions'));
    }

    if (!isset($_POST['terms_of_use']) || ('on' !== $_POST['terms_of_use'])) {
        $result['errors']->add('terms_of_use', __('You must accept the terms of use to create the blog', 'dossier-functions'));
    }

    // Without XTEC Site Cloner, the blog would be created empty instead of as a copy of the template
    if (defined('DOSSIER_MASTER_BLOG') && !function_exists('xtec_site_cloner_copy')) {
        error_log('Dossier: the blog of the sign-up cannot be created because XTEC Site Cloner is not active');
        $result['errors']->add('blogname', __('The blog cannot be created right now. Please try again later.', 'dossier-functions'));
    }

    return $result;
}

/**
 * The blogs created in the sign-up are a copy of the template blog.
 *
 * @param int $template_id ID of the template blog, or 0 if no template is copied.
 * @return int
 */
function dossier_signup_template($template_id): int
{
    if ((0 === (int)$template_id) && defined('DOSSIER_MASTER_BLOG') && dossier_is_blog_signup_submission()) {
        return DOSSIER_MASTER_BLOG;
    }

    return $template_id;
}

/**
 * Saves in the new blog the privacy and the visibility chosen in the form, and that the user accepted the terms of use.
 *
 * @param WP_Site $site The new blog.
 */
function dossier_signup_initialize_site($site): void
{
    if (!dossier_is_blog_signup_submission()) {
        return;
    }

    update_user_meta(get_current_user_id(), 'terms_of_use', 'accepted');

    $xtec_blog_public = (isset($_POST['xtec_blog_public']) && in_array($_POST['xtec_blog_public'], array('1', '2', '3'), true))
        ? $_POST['xtec_blog_public']
        : '1';
    update_blog_option($site->id, 'xtec_blog_public', $xtec_blog_public);

    // XTEC Site Cloner gives the new blog the visibility of the template
    wp_update_site($site->id, array('public' => (isset($_POST['blog_public']) && ('0' === $_POST['blog_public'])) ? 0 : 1));
}

/**
 * Extra form content for signup blog form: the terms of use, which must be accepted
 *
 * @param WP_Error $errors
 *
 * @author Sara Arjona
 * @author Xavier Nieto
 */
function dossier_signup_blogform($errors): void
{
    // Add styles and js files
    wp_enqueue_style('dossier-style', content_url() . '/mu-plugins/assets/styles/dossier-styles.css', array(), '1.2');
    wp_register_script('dossier-js', content_url() . '/mu-plugins/assets/javascript/dossier-js.js', array('jquery'), '1.2', true);
    wp_enqueue_script('dossier-js');

    $error = is_wp_error($errors) ? $errors->get_error_message('terms_of_use') : '';
    $checked = isset($_POST['terms_of_use']) && ('on' === $_POST['terms_of_use']);

    // Show the option to accept the terms of use
    ?>
    <div id="terms-of-use">
        <?php if ($error) : ?>
            <p class="error" id="wp-signup-terms-of-use-error"><?php echo esc_html($error); ?></p>
        <?php endif; ?>
        <label for="terms_of_use">
            <input type="checkbox" name="terms_of_use" id="terms_of_use" class="input" <?php checked($checked); ?> />
            <a id="text-terms-of-use" href="#terms-of-use"><?php _e('I accept the terms of use', 'dossier-functions'); ?></a>
        </label>
        <div id="conditions-terms-of-use">
            <p><?php echo get_site_option('xtec_terms_of_use'); ?></p>
        </div>
    </div>
    <?php
}

add_action('signup_blogform', 'dossier_signup_blogform');

/**
 * Block access to blog creation if the user already have their allowed blog
 *
 * @param string $active_signup Registration type. The value can be 'all', 'none', 'blog', or 'user'.
 * @return string $active_signup Registration type, modified if condition is met
 *
 * @author Toni Ginard
 */
function dossier_one_blog_only($active_signup): string
{
    $current_user_id = get_current_user_id();

    // Check for a logged user
    if ($current_user_id > 0) {
        $user_login = get_userdata($current_user_id)->data->user_login;
        $blogs = get_blogs_of_user($current_user_id);

        foreach ($blogs as $blog) {
            if (trim($blog->path, '/') === $user_login) {
                $active_signup = 'none';
                echo '<div id="signup-not-allowec" class="dossier-signup-not-allowed">';
                _e('You already have your personal blog', 'dossier-functions');
                echo ': <a href="' . $blog->siteurl . '" target="_blank">' . $blog->siteurl . '</a>';
                echo '</div>';
            }
        }

    }

    return $active_signup;
}

add_filter('wpmu_active_signup', 'dossier_one_blog_only');

/**
 * Add field to edit terms of use in network settings
 *
 * @author Xavier Nieto
 */
function dossier_show_terms_of_use(): void
{
    ?>
    <h2><?php
        _e('Terms of use', 'dossier-functions'); ?></h2>
    <table class="form-table">
        <tr>
            <th scope="row">
                <label for="terms_of_use"><?php _e('Terms of use', 'dossier-functions'); ?></label>
            </th>
            <td>
                <textarea name="terms_of_use" id="terms_of_use" aria-describedby="terms-of-use-desc" rows="10" cols="45"
                          class="large-text"><?php echo esc_textarea(get_site_option('xtec_terms_of_use')); ?></textarea>
                <p class="description" id="terms-of-use-desc">
                    <?php
                    _e('Allowed HTML:', 'dossier-functions'); ?>
                    <em>&lt;div&gt;</em>, <em>&lt;span&gt;</em>, <em>&lt;strong&gt;</em>,
                    <em>&lt;em&gt;</em>, <em>&lt;p&gt;</em>, <em>&lt;a&gt;</em>, <em>&lt;br&gt;</em>,
                    <em>&lt;h1&gt;</em>, <em>&lt;h2&gt;</em>, <em>&lt;h3&gt;</em>, <em>&lt;h4&gt;</em>,
                    <em>&lt;h5&gt;</em>, <em>&lt;h6&gt;</em>
                </p>
            </td>
        </tr>
    </table>
    <?php
}

add_filter('wpmu_options', 'dossier_show_terms_of_use', 10, 0);

/**
 * Update field "terms of use" network settings page
 *
 * @author Xavier Nieto
 */
function dossier_update_terms_of_use(): void
{
    if (isset($_POST['terms_of_use'])) {
        update_site_option('xtec_terms_of_use', stripslashes($_POST['terms_of_use']));
    }
}

add_action('update_wpmu_options', 'dossier_update_terms_of_use', 10, 0);

/**
 * Class to add a new field to the options | reading page
 *
 * @author Toni Ginard
 */
class dossier_add_settings_field
{
    public function __construct()
    {
        add_action('admin_init', array($this, 'register_fields'));
        add_action('signup_blogform', array($this, 'fields_html'), 1);
    }

    public function register_fields(): void
    {
        register_setting('reading', 'extra_blog_description', 'esc_attr');
        add_settings_field('extra_blog_desc_id', __('Privacy', 'dossier-functions'), array($this, 'fields_html'), 'reading');
    }

    /**
     * HTML for the extra setting
     */
    public function fields_html(): void
    {
        if (!is_admin() && isset($_POST['xtec_blog_public']) && in_array($_POST['xtec_blog_public'], array('1', '2', '3'), true)) {
            // Form of wp-signup.php shown again with errors: keep the choice of the user
            $xtec_blog_public = $_POST['xtec_blog_public'];
        } else {
            $xtec_blog_public = get_option('xtec_blog_public', false);
            $xtec_blog_public = (false === $xtec_blog_public) ? '1' : (string)$xtec_blog_public;
        }

        ?>
        <p>
            <?php
            if (!is_admin()) {
                echo '<label>' . __('Privacy:', 'dossier-functions') . '</label>';
            }
            ?>
            <label class="checkbox" for="blog-private-1">
                <input id="blog-private-1" type="radio" name="xtec_blog_public" value="1" <?php
                if ('1' === $xtec_blog_public) {
                    echo 'checked="checked"';
                } ?> />
                <?php
                _e('Visible to everybody (public)', 'dossier-functions'); ?>
            </label>
            <br/>
            <label class="checkbox" for="blog-private-2">
                <input id="blog-private-2" type="radio" name="xtec_blog_public" value="2" <?php
                if ('2' === $xtec_blog_public) {
                    echo 'checked="checked"';
                } ?> />
                <?php
                _e('Visible only to XTEC users (restricted)', 'dossier-functions'); ?>
            </label>
            <br/>
            <label class="checkbox" for="blog-private-3">
                <input id="blog-private-3" type="radio" name="xtec_blog_public" value="3" <?php
                if ('3' === $xtec_blog_public) {
                    echo 'checked="checked"';
                } ?> />
                <?php
                _e('Visible only to the owner (private)', 'dossier-functions'); ?>
            </label>
        </p>
        <?php
    }
}

new dossier_add_settings_field();

/**
 * Save extra param to wp_options
 *
 * @param $whitelist_options
 * @return array
 *
 * @author Toni Ginard
 */
function dossier_save_extra_options($whitelist_options): array
{
    $whitelist_options['reading'][] = 'xtec_blog_public';
    return $whitelist_options;
}

add_filter('whitelist_options', 'dossier_save_extra_options');

/**
 * Access control to the blog. Blocks access depending on the privacy configuration
 *
 * @author Toni Ginard
 */
function dossier_access_control(): void
{
    // Validators get the role in the blog they visit, wherever they logged in. With OAuth, the login is always in the
    // main site, so wp_login doesn't give them the role in the other blogs
    if (is_user_logged_in()) {
        dossier_switch_blog();
    }

    $xtec_blog_public = get_option('xtec_blog_public');

    // Block access to anonymous access. Done here to avoid duplication of code
    if (('2' === $xtec_blog_public) || ('3' === $xtec_blog_public)) {
        $current_user_id = get_current_user_id();
        if (0 === $current_user_id) {
            add_action('template_redirect', 'auth_redirect'); // auth_redirect is a WordPress core function
            add_action('login_form', 'dossier_redirect_login_message');
            return;
        }
        $user = wp_get_current_user();
        $is_validator = (in_array('validator', $user->roles));
    }

    switch ($xtec_blog_public) {
        case '1': // Public (Nothing done at the moment)
            break;

        case '2': // Access only for xtec users and network admins
            $is_xtec_address = (substr(get_userdata($current_user_id)->data->user_email, -(strlen('@xtec.cat'))) === '@xtec.cat');

            // Allow access to XTEC Users and network admins
            if (!$is_xtec_address && !is_super_admin() && !$is_validator) {
                wp_die(sprintf(__('This site is only available to XTEC users. Please go to <a href="%1$s">main site</a> to log in again.', 'dossier-functions'), network_site_url()));
            }
            break;

        case '3': // Access only to owner and network admins
            $user_name = get_userdata($current_user_id)->data->user_login;
            $owner = trim(get_blog_details(get_current_blog_id())->path, '/');

            if (($owner !== $user_name) && !is_super_admin() && !$is_validator) {
                wp_die(sprintf(__('You are logged as %1$s, but this site is only available to its owner (%2$s). Go to <a href="%3$s">main site</a>.', 'dossier-functions'), $user_name, $owner, network_site_url()));
            }
            break;
    }
}

add_action('init', 'dossier_access_control');
remove_action('wp_login', 'dossier_access_control'); // Deactivate access control in login page

/**
 * Shows a message to inform about the reason why the blog cannot be accessed. Called from dossier_access_control
 *
 * @author Toni Ginard
 */
function dossier_redirect_login_message(): void
{
    $xtec_blog_public = get_option('xtec_blog_public');

    $message = match ($xtec_blog_public) {
        '2' => __('Access to this site is restricted to XTEC users. Please log in using an XTEC account to continue.', 'dossier-functions'),
        '3' => __('Access to this site is restricted to the site owner. Please log in using your XTEC account if you are the owner.', 'dossier-functions'),
        default => '',
    };

    echo '<div style="margin: 5px 0 10px 0; padding: 5px; border: 2px solid #ffb900; color: #ffb900; font-weight: bold;">' . $message . '</div>';
}

/**
 * Adds the validator role
 *
 * @author Toni Ginard
 */
function dossier_add_validator(): void
{
    add_role('validator', __('Validator', 'dossier-functions'), array(
        'read' => true,
        'read_private_pages' => true,
        'read_private_posts' => true,
    ));
}

add_action('init', 'dossier_add_validator');

/**
 * If user is validator (global flag) automatically add this role to the user in the blog where they are logging in
 *
 * @param $user_login
 * @param $user
 *
 * @author Toni Ginard
 */
function dossier_set_as_validator($user_login, $user): void
{
    $xtec_is_validator = get_user_meta($user->ID, 'xtec_is_validator', true);

    if (!empty($xtec_is_validator) && ('1' == $xtec_is_validator)) {
        if ((!in_array('editor', $user->roles, true) && !in_array('administrator', $user->roles, true))
            || !is_super_admin()) {
            $user->add_role('validator');
        }
    }
}

add_action('wp_login', 'dossier_set_as_validator', 999, 2);

/**
 * When a user is validator and visits another blog after logging, add the validator role in the new blog
 *
 * @author Toni Ginard
 */
function dossier_switch_blog(): void
{
    $current_user_id = get_current_user_id();
    if (0 === $current_user_id) {
        return;
    }

    $xtec_is_validator = get_user_meta($current_user_id, 'xtec_is_validator', true);

    if (!empty($xtec_is_validator) && ('1' === $xtec_is_validator)) {
        // The current user, so that the role is also seen in the rest of the request (dossier_access_control())
        $user = wp_get_current_user();
        if ((!in_array('editor', $user->roles, true) && !in_array('administrator', $user->roles, true))
            || !is_super_admin()) {
            $user->add_role('validator');
        }
    }
}

add_action('switch_blog', 'dossier_switch_blog');

/**
 * When a user is validator and logs out, remove the role from all the blogs where they have a role assigned
 *
 * @param int $user_id ID of the user who logs out. wp_logout is fired once the current user is already 0
 *
 * @author Toni Ginard
 */
function dossier_unset_as_validator($user_id = 0): void
{
    $current_user_id = (int)$user_id;
    $xtec_is_validator = get_user_meta($current_user_id, 'xtec_is_validator');

    // If a user have ever been a validator, is convenient to ensure its validator role has been removed to avoid concurrency issues
    if (!empty($xtec_is_validator)) {

        // Remove validator role from all the blogs
        $user_blogs = get_blogs_of_user($current_user_id);
        $blog_id = get_current_blog_id();
        foreach ($user_blogs as $blog) {
            if ($blog->userblog_id !== $blog_id) {  // Current blog already processed
                switch_to_blog($blog->userblog_id);
                $user = get_user_by('id', $current_user_id); // Must be after the blog switch to reload roles
                if (in_array('validator', $user->roles)) {
                    $user->remove_role('validator');
                }
                restore_current_blog();
            }
        }

        // Remove role in current blog. Must be done after the removal in all the blogs.
        $user = get_user_by('id', $current_user_id);
        if (in_array('validator', $user->roles)) {
            $user->remove_role('validator');
        }
    }
}

add_action('wp_logout', 'dossier_unset_as_validator', 10, 1);

/**
 * Add column validator in wp-admin/network/users.php
 *
 * @param $users_columns
 * @return mixed
 *
 * @author Toni Ginard
 */
function dossier_ms_users_list_add_column($users_columns): mixed
{
    $users_columns['validator'] = __('Validator', 'dossier-functions');
    return $users_columns;
}

add_filter('wpmu_users_columns', 'dossier_ms_users_list_add_column');

/**
 * Populate column Validator shown in wp-admin/network/users.php
 *
 * @param $void
 * @param $column_name
 * @param $user_id
 *
 * @author Toni Ginard
 */
function dossier_manage_users_custom_column($void, $column_name, $user_id): void
{
    $xtec_is_validator = get_user_meta($user_id, 'xtec_is_validator');
    if (is_array($xtec_is_validator)) {
        $xtec_is_validator = reset($xtec_is_validator);
    }

    if ('1' === $xtec_is_validator) {
        _e('Validator', 'dossier-functions');
    }
}

add_action('manage_users_custom_column', 'dossier_manage_users_custom_column', 10, 3);

/**
 * Hide validators to blog admins. Only superadmins can see them in users list
 *
 * @param $args
 * @return mixed
 */
function dossier_users_list_table_query_args($args): mixed
{
    if (!is_super_admin()) {
        $args['role__not_in'] = 'validator';
    }
    return $args;
}

add_filter('users_list_table_query_args', 'dossier_users_list_table_query_args');

/**
 * Add option to grant validator privileges in wp-admin/network/user-edit.php
 *
 * @param $profileuser
 *
 * @author Toni Ginard
 */
function dossier_add_validator_option_form($profileuser): void
{
    $validator = get_user_meta($profileuser->ID, 'xtec_is_validator');
    $xtec_is_validator = (is_array($validator)) ? reset($validator) : '0';
    ?>
    <table class="form-table">
        <tr>
            <th><?php
                _e('Validator', 'dossier-functions'); ?></th>
            <td>
                <fieldset>
                    <legend class="screen-reader-text"></legend>
                    <label class="checkbox" for="is-validator">
                        <input id="is-validator" type="checkbox" name="is_validator" <?php
                        if ('1' === $xtec_is_validator) {
                            echo 'checked="checked"';
                        } ?> />
                        <?php
                        _e('Grant this user validator capabilities', 'dossier-functions'); ?>
                    </label>
                </fieldset>
            </td>
        </tr>
    </table>
    <?php
}

add_action('edit_user_profile', 'dossier_add_validator_option_form');

/**
 * Save validator flag in wp_usermeta
 *
 * @param $user_id
 *
 * @author Toni Ginard
 */
function dossier_update_validator_flag($user_id): void
{
    if (isset($_POST['is_validator']) && ($_POST['is_validator'] === 'on')) {
        update_user_meta($user_id, 'xtec_is_validator', '1');
    } else {
        update_user_meta($user_id, 'xtec_is_validator', '0');
    }
}

add_action('edit_user_profile_update', 'dossier_update_validator_flag');

/**
 * Class dossier_widget_latest_blogs. Creates the widget that shows the lastest created blogs
 */
class dossier_widget_latest_blogs extends WP_Widget
{

    public function __construct()
    {
        $widget_ops = array(
            'classname' => 'dossier_latest_blogs',
            'description' => __('Latest created blogs', 'dossier-functions'),
        );
        parent::__construct('dossier_widget_latest_blogs', __('Latest blogs', 'dossier-functions'), $widget_ops);
    }

    /**
     * Outputs the content of the widget
     *
     * @param array $args
     * @param array $instance
     *
     * @author Toni Ginard
     */
    public function widget($args, $instance): void
    {
        $title = (!empty($instance['title'])) ? $instance['title'] : __('Latest created blogs', 'dossier-functions');
        $title = apply_filters('widget_title', $title, $instance, $this->id_base);
        $number_of_blogs = absint($instance['number_of_blogs'] ?? 0) ?: 5;

        echo $args['before_widget'];
        echo $args['before_title'] . esc_html($title) . $args['after_title'];
        echo '<ul>';

        foreach ($this->get_latest_public_blogs($number_of_blogs) as $blog) {
            echo '<li><a href="' . esc_url(get_site_url($blog->id)) . '" target="_blank">' . esc_html(trim($blog->path, '/')) . '</a></li>';
        }

        echo '</ul>';
        echo $args['after_widget'];
    }

    /**
     * Gets the latest created blogs which are visible to everybody (xtec_blog_public is 1 or not set). The main site
     * and the template of the new blogs (DOSSIER_MASTER_BLOG) are not blogs of users, so they are left out.
     *
     * @param int $number_of_blogs Maximum number of blogs.
     * @return WP_Site[]
     */
    private function get_latest_public_blogs(int $number_of_blogs): array
    {
        $excluded = array(get_main_site_id());
        if (defined('DOSSIER_MASTER_BLOG')) {
            $excluded[] = (int)DOSSIER_MASTER_BLOG;
        }

        // Some blogs are private or of restricted access, so the blogs are read in pages until there are enough
        $page_size = $number_of_blogs * 2;
        $offset = 0;
        $blogs = array();

        do {
            $sites = get_sites(array(
                'site__not_in' => $excluded,
                'public' => 1,
                'archived' => 0,
                'spam' => 0,
                'deleted' => 0,
                'orderby' => 'registered',
                'order' => 'DESC',
                'number' => $page_size,
                'offset' => $offset,
            ));

            foreach ($sites as $site) {
                $xtec_blog_public = get_blog_option($site->id, 'xtec_blog_public', false);
                if ((false === $xtec_blog_public) || ('1' === (string)$xtec_blog_public)) {
                    $blogs[] = $site;
                    if (count($blogs) >= $number_of_blogs) {
                        break 2;
                    }
                }
            }

            $offset += $page_size;
        } while (count($sites) === $page_size);

        return $blogs;
    }

    /**
     * Outputs the options form on admin
     *
     * @param array $instance The widget options
     *
     * @author Toni Ginard
     */
    public function form($instance): void
    {
        $title = !empty ($instance['title']) ? $instance['title'] : __('Latest created blogs', 'dossier-functions');
        $number_of_blogs = absint($instance['number_of_blogs'] ?? 0) ?: 5;
        ?>

        <p>
            <label for="<?php
            echo esc_attr($this->get_field_id('title')); ?>"><?php
                _e('Widget title:', 'dossier-functions'); ?></label>
            <input class="widefat" id="<?php
            echo esc_attr($this->get_field_id('title')); ?>" name="<?php
            echo esc_attr($this->get_field_name('title')); ?>" type="text" value="<?php
            echo esc_attr($title); ?>"/>
        </p>
        <p>
            <label for="<?php
            echo esc_attr($this->get_field_id('number_of_blogs')); ?>"><?php
                _e('Maximum number of blogs:', 'dossier-functions'); ?></label>
            <input class="widefat" id="<?php
            echo esc_attr($this->get_field_id('number_of_blogs')); ?>" name="<?php
            echo esc_attr($this->get_field_name('number_of_blogs')); ?>" type="text" value="<?php
            echo esc_attr($number_of_blogs); ?>"/>
        </p>

        <?php
    }

    /**
     * Processing widget options on save
     *
     * @param array $new_instance The new options
     * @param array $old_instance The previous options
     * @return array
     *
     * @author Toni Ginard
     */
    public function update($new_instance, $old_instance): array
    {
        $instance = array();
        $instance['title'] = (!empty($new_instance['title'])) ? strip_tags($new_instance['title']) : '';
        $instance['number_of_blogs'] = absint($new_instance['number_of_blogs'] ?? 0) ?: 5;

        return $instance;
    }
}

// Register widget
add_action('widgets_init', function () {
    register_widget('dossier_widget_latest_blogs');
});
