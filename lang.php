<?php
// Handle language switch via URL parameter (?lang=da or ?lang=en)
if (isset($_GET['lang']) && in_array($_GET['lang'], ['da', 'en'], true)) {
    $_SESSION['lang'] = $_GET['lang'];
}

// Fallback to environment variable DEFAULT_LANG or 'da'
$current_lang = $_SESSION['lang'] ?? (getenv('DEFAULT_LANG') ?: 'da');
if (!in_array($current_lang, ['da', 'en'], true)) {
    $current_lang = 'da';
}

// Translation dictionary
$translations = [
    'da' => [
        // Navigation
        'nav_receivers'     => 'Modtagere',
        'nav_new_receiver'  => 'Ny modtager',
        'nav_send_sms'      => 'Send SMS',
        'nav_sms_log'       => 'SMS log',
        'nav_users'         => 'Admin',
        'nav_logout'        => 'Log af',

        // Login
        'login_title'       => 'Log ind',
        'login_username'    => 'Brugernavn',
        'login_password'    => 'Adgangskode',
        'login_btn'         => 'Log ind',
        'login_error'       => 'Ugyldigt brugernavn eller adgangskode.',
        'login_forgot_link' => 'Glemt adgangskode?',

        // Change Password
        'pw_change_title'   => 'Skift adgangskode',
        'pw_change_notice'  => 'Da dette er dit første login, skal du vælge en ny personlig adgangskode.',
        'pw_new'            => 'Ny adgangskode (min. 10 tegn, inkl. stort/lille bogstav, tal og specialtegn)',
        'pw_confirm'        => 'Bekræft ny adgangskode',
        'pw_btn_save'       => 'Gem ny adgangskode',
        'pw_err_short'      => 'Adgangskoden skal være på mindst 10 tegn.',
        'pw_err_weak'       => 'Adgangskoden er for svag. Brug mindst ét stort bogstav, ét lille bogstav, ét tal og ét specialtegn, og undgå simple talrækker.',
        'pw_err_mismatch'   => 'De to adgangskoder er ikke ens.',
        'pw_err_same'       => 'Den nye adgangskode må ikke være den samme som din nuværende adgangskode.',

        // Forgot Password
        'fp_title'          => 'Nulstil adgangskode',
        'fp_intro'          => 'Indtast dit brugernavn for at modtage en 6-cifret engangskode på det tilknyttede mobilnummer.',
        'fp_btn_send_code'  => 'Send engangskode via SMS',
        'fp_code_sent'      => 'Hvis brugernavnet findes og har et registreret mobilnummer, er der sendt en 6-cifret kode via SMS (gyldig i 10 minutter).',
        'fp_sms_body'       => 'Din engangskode til SMS Tools er: %s (gyldig i 10 minutter).',
        'fp_code_label'     => '6-cifret engangskode fra SMS',
        'fp_btn_reset'      => 'Nulstil adgangskode',
        'fp_err_invalid'    => 'Ugyldig eller udløbet engangskode.',
        'fp_err_attempts'   => 'For mange forkerte forsøg. Anmod om en ny engangskode.',
        'fp_success'        => 'Din adgangskode er nu nulstillet. Du kan logge ind med din nye adgangskode.',
        'fp_back_login'     => 'Tilbage til log ind',

        // Admin Users
        'admin_title'            => 'Administration – Bruger-logins',
        'admin_add_heading'      => 'Tilføj nyt bruger-login',
        'admin_username'         => 'Brugernavn',
        'admin_ph_username'      => 'f.eks. leder2',
        'admin_temp_pw'          => 'Midlertidig adgangskode (min. 8 tegn)',
        'admin_role'             => 'Rolle',
        'admin_role_user'        => 'Bruger (kan sende SMS og redigere Modtagere)',
        'admin_role_admin'       => 'Administrator (kan også oprette/slette logins)',
        'admin_role_short_user'  => 'Bruger',
        'admin_role_short_admin' => 'Administrator',
        'admin_recovery_phone'   => 'Gendannelses-mobil (valgfri, til SMS-kode)',
        'admin_btn_create'       => 'Opret login',
        'admin_existing_title'   => 'Eksisterende logins',
        'admin_log_heading'      => 'SMS log',
        'admin_col_user'         => 'Brugernavn',
        'admin_col_role'         => 'Rolle',
        'admin_col_recovery'     => 'Gendannelses-mobil',
        'admin_col_action'       => 'Handling',
        'admin_confirm_delete'   => 'Er du sikker på, at du vil slette dette login?',
        'admin_btn_save'         => 'Gem',
        'admin_btn_delete'       => 'Slet',
        'admin_you'              => '(Dig selv)',
        'admin_err_fields'       => 'Angiv et brugernavn og en midlertidig adgangskode på mindst 8 tegn.',
        'admin_err_exists'       => 'Brugernavnet \'%s\' er allerede i brug.',
        'admin_msg_created'      => 'Login \'%s\' er oprettet (skal skifte adgangskode ved første login).',
        'admin_msg_updated'      => 'Brugeroplysninger opdateret.',
        'admin_msg_deleted'      => 'Bruger-login slettet.',
        'admin_footer_heading'   => 'Fast bundtekst i SMS til alle',
        'admin_footer_label'     => 'Tekst der automatisk tilføjes nederst i beskeden (lad stå tom for ingen tekst)',
        'admin_footer_btn'       => 'Gem bundtekst',
        'admin_footer_updated'   => 'Fast bundtekst er opdateret.',
        'admin_greeting_heading' => 'Personlig hilsen i SMS (fornavn)',
        'admin_greeting_label'   => 'Hilsen før modtagerens fornavn, maks. 30 tegn (f.eks. Hej eller Dear – lad stå tom for ingen hilsen)',
        'admin_greeting_none'    => 'Ingen personlig hilsen',
        'admin_greeting_btn'     => 'Gem hilsen',
        'admin_greeting_updated' => 'Personlig hilsen er opdateret.',

        // Receivers list
        'col_name'          => 'Navn',
        'col_firstname'     => 'Fornavn',
        'col_mobile'        => 'Mobil',
        'btn_edit'          => 'Rediger',
        'btn_delete'        => 'Slet',
        'confirm_delete'    => 'Er du sikker på, at du vil slette denne modtager?',

        // Insert / Update receiver
        'insert_title'      => 'Opret ny modtager',
        'update_title'      => 'Opdater modtager',
        'label_fullname'    => 'Fuldt navn',
        'ph_fullname'       => 'f.eks. Jens Jensen',
        'label_shortname'   => 'Fornavn (Kaldenavn)',
        'ph_shortname'      => 'f.eks. Jens',
        'label_cellphone'   => 'Mobilnummer (inkl. landekode, f.eks. +45...)',
        'btn_save_contact'  => 'Gem modtager',
        'btn_save_changes'  => 'Gem ændringer',
        'err_not_found'     => 'Modtager blev ikke fundet.',

        // Send SMS
        'sms_title'         => 'Send SMS til alle modtagere',
        'sms_label_msg'     => 'Afsender:',
        'sms_ph_msg'        => 'Skriv din besked her...',
        'sms_chars'         => 'tegn',
        'sms_btn_send'      => 'Send SMS nu',
        'sms_btn_sending'   => 'Sender... Vent venligst',
        'sms_success'       => 'Succes! %d SMSer sendt fra <strong>%s</strong>. Pris: %s %s (ID: %s)',
        'sms_no_recipients' => 'Ingen modtagere fundet på denne liste.',
        'sms_api_error'     => 'Fejl fra GatewayAPI (HTTP %s): ',
        'sms_footer_notice'    => 'Følgende faste tekst tilføjes automatisk nederst i beskeden:',
        'sms_greeting_notice'  => 'Hver SMS starter automatisk med:',

        // SMS Log
        'log_recipients_count' => 'Antal modtagere',
        'log_message'          => 'Besked',
        'log_status'           => 'Status',
        'log_date'             => 'Dato',
    ],
    'en' => [
        // Navigation
        'nav_receivers'     => 'Contact List',
        'nav_new_receiver'  => 'New Contact',
        'nav_send_sms'      => 'Send SMS',
        'nav_sms_log'       => 'SMS Log',
        'nav_users'         => 'Admin',
        'nav_logout'        => 'Log out',

        // Login
        'login_title'       => 'Log in',
        'login_username'    => 'Username',
        'login_password'    => 'Password',
        'login_btn'         => 'Log in',
        'login_error'       => 'Invalid username or password.',
        'login_forgot_link' => 'Forgot password?',

        // Change Password
        'pw_change_title'   => 'Change Password',
        'pw_change_notice'  => 'Since this is your first login, you must choose a new personal password.',
        'pw_new'            => 'New Password (min. 10 chars, incl. upper/lowercase, number & special char)',
        'pw_confirm'        => 'Confirm New Password',
        'pw_btn_save'       => 'Save New Password',
        'pw_err_short'      => 'Password must be at least 10 characters long.',
        'pw_err_weak'       => 'Password is too weak. Include at least one uppercase letter, one lowercase letter, one number, and one special character, and avoid common sequences.',
        'pw_err_mismatch'   => 'The two passwords do not match.',
        'pw_err_same'       => 'The new password cannot be the same as your current password.',

        // Forgot Password
        'fp_title'          => 'Reset Password',
        'fp_intro'          => 'Enter your username to receive a 6-digit one-time code on your registered mobile number.',
        'fp_btn_send_code'  => 'Send One-Time Code via SMS',
        'fp_code_sent'      => 'If the username exists and has a registered mobile number, a 6-digit code has been sent via SMS (valid for 10 minutes).',
        'fp_sms_body'       => 'Your SMS Tools verification code is: %s (valid for 10 minutes).',
        'fp_code_label'     => '6-digit verification code from SMS',
        'fp_btn_reset'      => 'Reset Password',
        'fp_err_invalid'    => 'Invalid or expired verification code.',
        'fp_err_attempts'   => 'Too many failed attempts. Please request a new code.',
        'fp_success'        => 'Your password has been reset. You can now log in with your new password.',
        'fp_back_login'     => 'Back to log in',

        // Admin Users
        'admin_title'            => 'Administration – User Logins',
        'admin_add_heading'      => 'Add New User Login',
        'admin_username'         => 'Username',
        'admin_ph_username'      => 'e.g. leader2',
        'admin_temp_pw'          => 'Temporary Password (min. 8 characters)',
        'admin_role'             => 'Role',
        'admin_role_user'        => 'User (can send SMS and manage contacts)',
        'admin_role_admin'       => 'Administrator (can also create/delete logins)',
        'admin_role_short_user'  => 'User',
        'admin_role_short_admin' => 'Administrator',
        'admin_recovery_phone'   => 'Recovery Mobile (optional, for SMS reset code)',
        'admin_btn_create'       => 'Create Login',
        'admin_existing_title'   => 'Existing Logins',
        'admin_log_heading'      => 'SMS Log',
        'admin_col_user'         => 'Username',
        'admin_col_role'         => 'Role',
        'admin_col_recovery'     => 'Recovery Mobile',
        'admin_col_action'       => 'Action',
        'admin_confirm_delete'   => 'Are you sure you want to delete this login?',
        'admin_btn_save'         => 'Save',
        'admin_btn_delete'       => 'Delete',
        'admin_you'              => '(You)',
        'admin_err_fields'       => 'Please enter a username and a temporary password of at least 8 characters.',
        'admin_err_exists'       => 'The username \'%s\' is already in use.',
        'admin_msg_created'      => 'Login \'%s\' has been created (must change password on first login).',
        'admin_msg_updated'      => 'User details updated.',
        'admin_msg_deleted'      => 'User login deleted.',
        'admin_footer_heading'   => 'Fixed Footer Text in Broadcast SMS',
        'admin_footer_label'     => 'Text automatically appended to the bottom of the message (leave empty for none)',
        'admin_footer_btn'       => 'Save Footer Text',
        'admin_footer_updated'   => 'Fixed footer text updated.',
        'admin_greeting_heading' => 'Personal SMS Greeting (First Name)',
        'admin_greeting_label'   => 'Greeting prefix before recipient first name, max. 30 chars (e.g. Hej or Dear – leave empty to disable)',
        'admin_greeting_none'    => 'No personal greeting',
        'admin_greeting_btn'     => 'Save Greeting',
        'admin_greeting_updated' => 'Personal greeting updated.',

        // Receivers list
        'col_name'          => 'Full Name',
        'col_firstname'     => 'First Name',
        'col_mobile'        => 'Mobile',
        'btn_edit'          => 'Edit',
        'btn_delete'        => 'Delete',
        'confirm_delete'    => 'Are you sure you want to delete this contact?',

        // Insert / Update receiver
        'insert_title'      => 'Create New Contact',
        'update_title'      => 'Update Contact',
        'label_fullname'    => 'Full Name',
        'ph_fullname'       => 'e.g. John Doe',
        'label_shortname'   => 'First Name (Nickname)',
        'ph_shortname'      => 'e.g. John',
        'label_cellphone'   => 'Mobile Number (incl. country code, e.g. +45...)',
        'btn_save_contact'  => 'Save Contact',
        'btn_save_changes'  => 'Save Changes',
        'err_not_found'     => 'Contact not found.',

        // Send SMS
        'sms_title'         => 'Send SMS to All Contacts',
        'sms_label_msg'     => 'Sender:',
        'sms_ph_msg'        => 'Write your message here...',
        'sms_chars'         => 'characters',
        'sms_btn_send'      => 'Send SMS Now',
        'sms_btn_sending'   => 'Sending... Please wait',
        'sms_success'       => 'Success! %d SMS sent from <strong>%s</strong>. Cost: %s %s (ID: %s)',
        'sms_no_recipients' => 'No contacts found in this list.',
        'sms_api_error'     => 'GatewayAPI Error (HTTP %s): ',
        'sms_footer_notice'    => 'The following fixed text is automatically added at the bottom of the message:',
        'sms_greeting_notice'  => 'Each SMS automatically starts with:',

        // SMS Log
        'log_recipients_count' => 'Recipients',
        'log_message'          => 'Message',
        'log_status'           => 'Status',
        'log_date'             => 'Date',
    ]
];

/**
 * Helper function to retrieve translated strings.
 */
function __(string $key, ...$args): string {
    global $translations, $current_lang;
    $text = $translations[$current_lang][$key] ?? $translations['da'][$key] ?? $key;
    return !empty($args) ? vsprintf($text, $args) : $text;
}
