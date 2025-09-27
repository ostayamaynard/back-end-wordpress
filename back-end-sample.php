<?php


require_once __DIR__."/classes/helper.php";

const DEFAULT_COUNTRY = "Australia";
const CONTACT_SOURCE = "Website";

// Push data to zoho after successfull woocommerce order
function send_order_to_zoho_for_cheque( $order_id, $data ) {
    $log_file_path = __DIR__."/squirrel-integrations.log";
    $log_helper = new Helper(null, $log_file_path);

    if(!is_plugin_active("wpzohocrm-plugin/index.php")){
        $log_helper->sq_insert_logs($log_file_path, "ERROR: OAuth plugin is not active.");
        return;
    }
    
    if(!class_exists("SquirrelClient")){
        $log_helper->sq_insert_logs($log_file_path, "ERROR: SquirrelClient is not accessible, OAuth plugin may not have been loaded or set up properly.");
        return;
    }

    try {
        $sc = new SquirrelClient();
    } catch (Exception $e) {
        $log_helper->sq_insert_logs($log_file_path, "Error while generating Zoho connection. ".$e->getMessage());
        return;
    }

    $order = wc_get_order( $order_id );
    if($order->get_payment_method() === 'cheque') {
        $helper = new Helper($sc, $log_file_path);
        $order_data = $helper->get_order_array($order_id);

        if($order_data) {
            $response = $helper->push_order_to_crm($order_data);
        }

    }
    //$order->update_staus("processing");

}
add_filter( 'woocommerce_order_status_on-hold', 'send_order_to_zoho_for_cheque', 10, 2 );

function send_order_to_zoho_for_stripe($order_id) {
    $log_file_path = __DIR__."/squirrel-integrations.log";
    $log_helper = new Helper(null, $log_file_path);

    if(!is_plugin_active("wpzohocrm-plugin/index.php")){
        $log_helper->sq_insert_logs("ERROR: OAuth plugin is not active.");
        return;
    }
    
    if(!class_exists("SquirrelClient")){
        $log_helper->sq_insert_logs("ERROR: SquirrelClient is not accessible, OAuth plugin may not have been loaded or set up properly.");
        return;
    }

    try {
        $sc = new SquirrelClient();
    } catch (Exception $e) {
        $log_helper->sq_insert_logs("Error while generating Zoho connection. ".$e->getMessage());
        return;
    }

    $order = wc_get_order( $order_id );
    if( $order->get_payment_method() === 'stripe' ) {
        $helper = new Helper($sc, $log_file_path);
        $order_data = $helper->get_order_array($order_id);

        if($order_data) {
            $response = $helper->push_order_to_crm($order_data);
        }

    }
}
add_action('woocommerce_payment_complete', 'send_order_to_zoho_for_stripe', 10, 1);

function send_order_to_zoho_for_free_purchase($order_id) {
    $log_file_path = __DIR__."/squirrel-integrations.log";
    $log_helper = new Helper(null, $log_file_path);

    if(!is_plugin_active("wpzohocrm-plugin/index.php")){
        $log_helper->sq_insert_logs("ERROR: OAuth plugin is not active.");
        return;
    }
    
    if(!class_exists("SquirrelClient")){
        $log_helper->sq_insert_logs("ERROR: SquirrelClient is not accessible, OAuth plugin may not have been loaded or set up properly.");
        return;
    }

    try {
        $sc = new SquirrelClient();
    } catch (Exception $e) {
        $log_helper->sq_insert_logs("Error while generating Zoho connection. ".$e->getMessage());
        return;
    }

    $order = wc_get_order( $order_id );
    if( $order->get_payment_method() === '' ) { // Free Purchase
        $helper = new Helper($sc, $log_file_path);
        $order_data = $helper->get_order_array($order_id);

        if($order_data) {
            $response = $helper->push_order_to_crm($order_data);
        }

    }
}
add_action('woocommerce_checkout_order_processed', 'send_order_to_zoho_for_free_purchase', 10, 1);

// Add custom fields to The Events Calendar REST API
add_filter('tribe_rest_event_data', function ($data) {
    $eventId = $data['id'];
    $newFields = [
        'zcrm_course_id'  => get_post_meta($eventId, '_ecp_custom_2', true),
    ];
    return array_merge($data, $newFields);
});

// REST APIs
function handle_upsert_course(WP_REST_Request $request) {
    $log_file_path = __DIR__."/squirrel-integrations.log";
    $log_helper = new Helper(null, $log_file_path);

    if(!is_plugin_active("wpzohocrm-plugin/index.php")){
        $log_helper->sq_insert_logs("ERROR: OAuth plugin is not active.");
        return;
    }
    
    if(!class_exists("SquirrelClient")){
        $log_helper->sq_insert_logs("ERROR: SquirrelClient is not accessible, OAuth plugin may not have been loaded or set up properly.");
        return;
    }

    try {
        $sc = new SquirrelClient();
    } catch (Exception $e) {
        $log_helper->sq_insert_logs("Error while generating Zoho connection. ".$e->getMessage());
        return;
    }

    $helper = new Helper($sc, $log_file_path);
    $parameters = $request->get_params();

    $apiKey = isset($parameters['api_key']) ? sanitize_text_field($parameters['api_key']) : '';
    if($apiKey !== "b5ee4f2bf1rr47a56e16ff945c919942") {
        return new WP_REST_Response('Invalid Request', 500);
    }

    //$helper->sq_insert_logs("Webhook Received for Course \nRequest Data: ".json_encode($parameters));

    // Search Venue and create if doesn't exists or update if exists
    $wp_venue_id = "";
    if(isset($parameters["venue"]) && !empty($parameters["venue"])) {
        $wp_venue_id = $helper->upsert_venue($parameters["venue"]);
    }
    $parameters["wp_venue_id"] = $wp_venue_id;

    // Search Organizer and create if doesn't exists or update if exists
    $wp_organizer_id = "";
    if(isset($parameters["organizer"]) && !empty($parameters["organizer"])) {
        $wp_organizer_id = $helper->upsert_organizer($parameters["organizer"]);
    }
    $parameters["wp_organizer_id"] = $wp_organizer_id;

    // Search Categories and create if doesn't exists
    $wp_event_category_ids = [];
    if(isset($parameters["categories"]) && !empty($parameters["categories"])) {
        foreach ($parameters["categories"] as $key => $category) {
            $wp_category_id = $helper->upsert_event_category($category);
            if($wp_category_id) {
                $wp_event_category_ids[] = $wp_category_id;
            }
        }
    }
    $parameters["wp_event_category_ids"] = $wp_event_category_ids;
    
    // Search Course and create if doesn't exists or update if exists
    $wp_event_resp = $helper->upsert_event($parameters);
    $parameters["wp_event_id"] = $wp_event_id = $wp_event_resp["wp_event_id"];
    $parameters["wp_event_attachment_id"] = $wp_event_resp["wp_event_attachment_id"];
    $parameters["wp_event_slug"] = $wp_event_resp["wp_event_slug"];
    $parameters["wp_event_status"] = $wp_event_resp["wp_event_status"];
    
    // Search Ticket and create if doesn't exists or update if exists
    $wp_ticket_id = "";
    if($wp_event_id) {
        $wp_ticket_id = $helper->upsert_ticket($parameters);
    } 
    $parameters["wp_ticket_id"] = $wp_ticket_id;

    $wp_event_series_id = "";
    // Search Event Series and create if doesn't exists, associate all the events
    if(isset($parameters["series"]) && !empty($parameters["series"]) && (boolean)$parameters["series"]["is_series"]) {
        $wp_event_series_id = $helper->upsert_event_series($parameters["series"], $parameters["zcrm_course_id"], $wp_event_id);
    }
    $parameters["wp_event_series_id"] = $wp_event_series_id;

    return new WP_REST_Response(array("response" => $parameters), 200);
}
function handle_update_registrations(WP_REST_Request $request) {
    $log_file_path = __DIR__."/squirrel-integrations.log";
    $log_helper = new Helper(null, $log_file_path);

    if(!is_plugin_active("wpzohocrm-plugin/index.php")){
        $log_helper->sq_insert_logs("ERROR: OAuth plugin is not active.");
        return;
    }
    
    if(!class_exists("SquirrelClient")){
        $log_helper->sq_insert_logs("ERROR: SquirrelClient is not accessible, OAuth plugin may not have been loaded or set up properly.");
        return;
    }

    try {
        $sc = new SquirrelClient();
    } catch (Exception $e) {
        $log_helper->sq_insert_logs("Error while generating Zoho connection. ".$e->getMessage());
        return;
    }

    $helper = new Helper($sc, $log_file_path);
    $parameters = $request->get_params();

    $apiKey = isset($parameters['api_key']) ? sanitize_text_field($parameters['api_key']) : '';
    if($apiKey !== "b5ee4f2bf1rr47a56e16ff945c919942") {
        return new WP_REST_Response('Invalid Request', 500);
    }

    //$helper->sq_insert_logs("Webhook Received for updating Course Registrations \nRequest Data: ".json_encode($parameters));

    if($parameters["wp_course_id"]) {
        update_post_meta($parameters["wp_course_id"], "_ecp_custom_20", $parameters["total_registrations"]); //Total Registrations
    }
    return new WP_REST_Response('Webhook Received', 200);
}
add_action('rest_api_init', function () {
    register_rest_route('squirrel-zoho-webhook/v1', '/upsert-course', array(
        'methods' => 'POST',
        'callback' => 'handle_upsert_course',
        'permission_callback' => '__return_true',
    ));
    register_rest_route('squirrel-zoho-webhook/v1', '/update-registrations', array(
        'methods' => 'POST',
        'callback' => 'handle_update_registrations',
        'permission_callback' => '__return_true',
    ));
});

// Add CRM Contact ID field to user profile
function zcrm_contact_id_field($user) {
    ?>
    <h3>Zoho CRM Integration</h3>
    <table class="form-table">
        <tr>
            <th><label for="zcrm_contact_id">ZCRM Contact ID</label></th>
            <td>
                <input type="text" name="zcrm_contact_id" id="zcrm_contact_id" value="<?php echo esc_attr(get_user_meta($user->ID, 'zcrm_contact_id', true)); ?>" class="regular-text" /><br />
                <span class="description">The ID of the Zoho CRM Contact Record</span>
            </td>
        </tr>
    </table>
    <?php
}
add_action('show_user_profile', 'zcrm_contact_id_field');
add_action('edit_user_profile', 'zcrm_contact_id_field');
function save_zcrm_contact_id_field($user_id) {
    if (!current_user_can('edit_user', $user_id)) {
        return false;
    }

    update_user_meta($user_id, 'zcrm_contact_id', sanitize_text_field($_POST['zcrm_contact_id']));
}
add_action('personal_options_update', 'save_zcrm_contact_id_field');
add_action('edit_user_profile_update', 'save_zcrm_contact_id_field');

// Remove unwanted filters when querying with _ecp_custom_2 i.e. zcrm_course_id
add_action('pre_get_posts', function($query) {
    // Ensure this modification applies to the intended query only
    if ($query->get('post_type') === 'tribe_events') {
        $meta_query = $query->get('meta_query');
        $has_custom_key = false;
        if (is_array($meta_query)) {
            foreach ($meta_query as $meta_condition) {
                if (isset($meta_condition['key']) && $meta_condition['key'] === '_ecp_custom_2') {
                    $has_custom_key = true;
                    break;
                }
            }
            // If _ecp_custom_2 exists, modify the query
            if ($has_custom_key) {
                foreach ($meta_query as $index => $meta_condition) {
                    if (isset($meta_condition['key']) && in_array($meta_condition['key'], ['_EventStartDate', '_EventEndDate'])) {
                        unset($meta_query[$index]);
                    }
                }
                // Set the modified meta query back
                $query->set('meta_query', $meta_query);
            }
        }
    }
});

// Ensure only one product is in the cart and set its quantity to 1
function enforce_single_quantity_per_product( $cart_item_data, $product_id, $variation_id ) {
    WC()->cart->empty_cart(); // Clear the cart
    $cart_item_data['quantity'] = 1; // Set quantity to 1 for the new product
    return $cart_item_data;
}
add_filter( 'woocommerce_add_cart_item_data', 'enforce_single_quantity_per_product', 10, 3 );

// Shortcode to display post description in the Event Series page
function custom_post_description_shortcode() {
    global $post;
    $post_content = get_post_field( 'post_content', get_the_ID() );
    return $post_content;
}
add_shortcode('sq_post_description', 'custom_post_description_shortcode');

// Don't show draft events
function restrict_draft_tribe_event() {
    if (is_singular('tribe_events')) {
        global $post;
        // Check if the post status is 'draft' and if the user is not an admin
        if ($post->post_status == 'draft' && !current_user_can('edit_post', $post->ID)) {
            //wp_redirect(home_url('/404'));
            wp_redirect( home_url() );
            exit;
        }
    }
}
add_action('template_redirect', 'restrict_draft_tribe_event');

function render_ticket_or_waitlist( ) {
    $event_id = get_the_ID(); // Get Event
    
    // If Event is cancelled show nothing 
    $event_status = get_post_meta($event_id, '_tribe_events_status', true);
    if($event_status == "canceled") {
        return "";
    }
    
    // If Event has passed show nothing
    $end_date = tribe_get_end_date($event_id, true, 'Y-m-d H:i:s');
    $end_timestamp = strtotime($end_date);
    $current_time = current_time('timestamp');
    if($current_time > $end_timestamp) {
        return "";
    }

    $ticket_ids = tribe_tickets()->where( 'event', $event_id )->get_ids(); //Get Event Tickets
    if(!empty($ticket_ids)) {
        
        $ticket_id = $ticket_ids[0];
        $ticket_handler = tribe('tickets.handler');
        $ticket_totals = $ticket_handler->get_ticket_totals($ticket_id);
        $wp_total_registrations = $ticket_totals['pending'] + $ticket_totals['sold'];
        $wp_stock = $ticket_totals['stock'];
        $crm_total_registrations = get_post_meta($event_id, '_ecp_custom_20', true);
        $maximum_registrations = get_post_meta($event_id, '_ecp_custom_9', true);

        // If course is public and start date in 8 days, then close registrations 
        $show_waitlist = false;
        $course_type = get_post_meta($event_id, '_ecp_custom_16', true);
        $start_date = tribe_get_start_date($event_id, true, 'Y-m-d');
        $start_date_timestamp = strtotime($start_date);
        $eight_days_from_now = strtotime('+8 days', $current_time);
        if ($start_date_timestamp < $eight_days_from_now && $course_type == "Public") {
            $show_waitlist = true;
        }

        if($crm_total_registrations >= $maximum_registrations || $wp_stock == 0  || $show_waitlist) {
            $event_title = get_post_field( 'post_title', $event_id );
            $zcrm_course_id = get_post_meta($event_id, '_ecp_custom_2', true);
            $wait_list = '
                <div class="elementor-widget-container">
                    <div class="elementor-button-wrapper">
                        <a class="elementor-button elementor-button-link elementor-size-sm" href="https://forms.zohopublic.com.au/onsitetrainingaustralia1/form/Waitlist/formperma/FkU6j-7Dz7uB_qtNKa_rR_0n6MckJKkFZA3oMxLrSYk?CourseName='.$event_title.'&CourseId='.$zcrm_course_id.'" style="
                            font-family: \'Barlow Condensed\', Sans-serif;
                            font-size: 22px;
                            font-weight: 600;
                            line-height: 22px;
                            letter-spacing: 0.5px;
                            background-color: #FF5E14;
                            border-radius: 5px;
                            padding: 15px;
                            color: #fff;
                            text-align: center;
                            text-decoration: none;
                            display: inline-block;
                        ">
                            <span class="elementor-button-content-wrapper">
                                <span class="elementor-button-text">JOIN WAITLIST</span>
                            </span>
                        </a>
                    </div>
                </div>
            ';
            echo $wait_list;
        } else {
            echo do_shortcode("[tribe_tickets post_id='".$event_id."']");
        }
    }
}
add_shortcode( 'sq_tribe_purchase_block', 'render_ticket_or_waitlist' );

// Currently not in Use
function tribe_event_series_shortcode( $atts ) {
    // Extract the attributes from the shortcode
    $atts = shortcode_atts( array(
        'series_id' => '', // Set the default value for series_id
    ), $atts, 'sq_tribe_event_series' );
    
    // Check if a series ID is provided
    if ( empty( $atts['series_id'] ) ) {
        return 'Please provide a valid event series ID.';
    } 

    // Fetch events in the series using tribe_events()
    $events = tribe_events()->where( 'series', $atts['series_id'] )->get_ids();

    if ( empty($events) ) {
        return 'No Courses Available.';
    }

    // Start building the output
    $output = '<div class="tribe-event-series">';
    
    foreach ( $events as $event_id ) {
        $event = tribe_get_event($event_id);
            
        $output .= '<div class="tribe-event">';
        $output .= '<p>' . esc_html( $event->post_title ) . '</p>';
        $output .= '<p>' . tribe_get_start_date($event->ID, true, 'Y-m-d H:i:s') . '</p>';
        $output .= '<p>' . tribe_get_end_date($event->ID, true, 'Y-m-d H:i:s') . '</p>';
        $output .= '</div>';
    }
    
    $output .= '</div>';
    
    return $output;
}
add_shortcode( 'sq_tribe_event_series', 'tribe_event_series_shortcode' );

// Currently not in Use
function tribe_events_dynamic_tag_shortcode() {
    // Get the post meta for the tag ID (replace 'your_meta_key' with your actual meta key)
    $tag_id = get_post_meta( get_the_ID(), 'your_meta_key', true );

    // Set a default tag ID if none exists
    if ( ! $tag_id ) {
        $tag_id = 51; // default value
    }

    // Return the tribe events list shortcode with the dynamic tag
    return do_shortcode('[tribe_events_list cost="yes" venue="yes" city="yes" region="yes" tags="#' . $tag_id . '"]');
}
add_shortcode('sq_tribe_events_list', 'tribe_events_dynamic_tag_shortcode');

// Add additional fee like stripe charge in checkout
add_action('woocommerce_cart_calculate_fees', 'add_credit_card_surcharge', 20, 1);
function add_credit_card_surcharge($cart) {
    // Exit if in admin area or AJAX request
    if (is_admin() && !defined('DOING_AJAX')) return;

    // Check the chosen payment method
    $chosen_gateway = WC()->session->get('chosen_payment_method');
    if ($chosen_gateway !== 'stripe') return; // Replace 'stripe' with your actual credit card gateway ID

    // Define the credit card surcharge rate (1.7%)
   // $credit_card_surcharge_rate = 0.017; // 1.7% as a decimal

    // Calculate the cart's total (excluding tax and shipping)
    $cart_total = $cart->cart_contents_total + $cart->get_shipping_total();

    // Calculate the surcharge
    $credit_card_surcharge = round($cart_total * 0.018 + 0.30, 2);

    // Add the surcharge to the cart (no GST applied)
    $cart->add_fee(__('Credit Card Processing Fee', 'squirrel-crm-connector'), $credit_card_surcharge, true, 'standard');
}

// add additional fields to the WooCommerce checkout page
// Hook into WooCommerce checkout fields
add_filter( 'woocommerce_checkout_fields', 'add_company_contact_fields' );
function add_company_contact_fields( $fields ) {

    unset($fields['billing']['billing_phone']);
    
    // Add custom fields with new labels
    $fields['billing']['billing_phone'] = array(
        'type'        => 'text',
        'label'       => __('Student Mobile', 'woocommerce'),
        'placeholder' => __('Enter Student Mobile', 'woocommerce'),
        'required'    => true,
        'class'       => array('form-row-first'),
        'priority'    => 21,
    );

    // Add Company Contact First Name field
    $fields['billing']['billing_company_contact_first_name'] = array(
        'type'        => 'text',
        'label'       => __('Company Contact First Name', 'squirrel-crm-connector'),
        'placeholder' => __('Enter First Name', 'squirrel-crm-connector'),
        'required'    => true,
        'class'       => array('form-row-wide'),
        'priority'    => 31, // Position after Company Name
    );

    // Add Company Contact Last Name field
    $fields['billing']['billing_company_contact_last_name'] = array(
        'type'        => 'text',
        'label'       => __('Company Contact Last Name', 'squirrel-crm-connector'),
        'placeholder' => __('Enter Last Name', 'squirrel-crm-connector'),
        'required'    => true,
        'class'       => array('form-row-wide'),
        'priority'    => 32,
    );

    // Add Company Contact Email field
    $fields['billing']['billing_company_contact_email'] = array(
        'type'        => 'email',
        'label'       => __('Company Contact Email', 'squirrel-crm-connector'),
        'placeholder' => __('Enter Contact Email', 'squirrel-crm-connector'),
        'required'    => true,
        'class'       => array('form-row-wide'),
        'priority'    => 33,
    );

    // Add Company Contact Phone field
    $fields['billing']['billing_company_contact_phone'] = array(
        'type'        => 'tel',
        'label'       => __('Company Contact Phone', 'squirrel-crm-connector'),
        'placeholder' => __('Enter Contact Phone', 'squirrel-crm-connector'),
        'required'    => true,
        'class'       => array('form-row-wide'),
        'priority'    => 34,
    );

    return $fields;
}

// Save the custom fields
add_action( 'woocommerce_checkout_update_order_meta', 'save_company_contact_fields' );
function save_company_contact_fields( $order_id ) {
    if ( ! empty( $_POST['billing_company_contact_first_name'] ) ) {
        update_post_meta( $order_id, '_billing_company_contact_first_name', sanitize_text_field( $_POST['billing_company_contact_first_name'] ) );
    }
    if ( ! empty( $_POST['billing_company_contact_last_name'] ) ) {
        update_post_meta( $order_id, '_billing_company_contact_last_name', sanitize_text_field( $_POST['billing_company_contact_last_name'] ) );
    }
    if ( ! empty( $_POST['billing_company_contact_email'] ) ) {
        update_post_meta( $order_id, '_billing_company_contact_email', sanitize_email( $_POST['billing_company_contact_email'] ) );
    }
    if ( ! empty( $_POST['billing_company_contact_phone'] ) ) {
        update_post_meta( $order_id, '_billing_company_contact_phone', sanitize_text_field( $_POST['billing_company_contact_phone'] ) );
    }
}

// Display the custom fields in the order details
add_action( 'woocommerce_admin_order_data_after_billing_address', 'display_company_contact_fields', 10, 1 );
function display_company_contact_fields( $order ) {
    echo '<p><strong>' . __( 'Company Contact First Name', 'squirrel-crm-connector' ) . ':</strong> ' . get_post_meta( $order->get_id(), '_billing_company_contact_first_name', true ) . '</p>';
    echo '<p><strong>' . __( 'Company Contact Last Name', 'squirrel-crm-connector' ) . ':</strong> ' . get_post_meta( $order->get_id(), '_billing_company_contact_last_name', true ) . '</p>';
    echo '<p><strong>' . __( 'Company Contact Email', 'squirrel-crm-connector' ) . ':</strong> ' . get_post_meta( $order->get_id(), '_billing_company_contact_email', true ) . '</p>';
    echo '<p><strong>' . __( 'Company Contact Phone', 'squirrel-crm-connector' ) . ':</strong> ' . get_post_meta( $order->get_id(), '_billing_company_contact_phone', true ) . '</p>';
}

// Remove validation on additional fields if company name is empty
add_filter('woocommerce_after_checkout_validation', 'skip_hidden_fields_validation', 10, 2);
function skip_hidden_fields_validation($data, $errors) {
    if (!isset($data['billing_company']) || trim($data['billing_company']) == '') {
        
        unset($errors->errors['billing_company_contact_first_name_required']);
        unset($errors->errors['billing_company_contact_last_name_required']);
        unset($errors->errors['billing_company_contact_email_required']);
        unset($errors->errors['billing_company_contact_phone_required']);

        unset($errors->error_data['billing_company_contact_first_name_required']);
        unset($errors->error_data['billing_company_contact_last_name_required']);
        unset($errors->error_data['billing_company_contact_email_required']);
        unset($errors->error_data['billing_company_contact_phone_required']);
    }
}