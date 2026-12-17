<?php
// Sign-in / account straight from checkout (account/checkout_auth)
$_['ac_cauth_expired']       = 'The session has expired. Refresh the page and try again.';
$_['ac_cauth_logged']        = 'You are signed in. Your details have been filled into the order.';
$_['ac_cauth_created']       = 'Your account has been created and your previous orders added to its history.';
$_['ac_cauth_login_failed']  = 'Could not sign in. Try again or check out as a guest.';
$_['ac_cauth_choose_title']  = 'Confirm your account details';
$_['ac_cauth_choose_text']   = 'Your e-mail is confirmed. Some details differ between your orders — choose the current ones:';
$_['ac_cauth_choose_btn']    = 'Save and continue';
$_['ac_cauth_f_firstname']   = 'First name';
$_['ac_cauth_f_lastname']    = 'Last name';
$_['ac_cauth_f_telephone']   = 'Phone';

// code by e-mail
$_['ac_error_logged']        = 'You are already signed in.';
$_['ac_error_email']         = 'Enter a valid e-mail address.';
$_['ac_error_code_wait']     = 'The code has already been sent. You can request it again in %d s.';
$_['ac_error_send']          = 'Could not send the code. Try again in a minute.';
$_['ac_error_code_invalid']  = 'The code is invalid. Request a new one.';
$_['ac_error_code_expired']  = 'The code has expired. Request a new one.';
$_['ac_error_code_attempts'] = 'Too many attempts. Request a new code.';
$_['ac_error_code_wrong']    = 'Wrong code. Check the e-mail and try again.';
$_['ac_mail_subject']        = 'Your sign-in code — %s';
$_['ac_mail_body']           = 'Your sign-in code: %s<br><br>The code is valid for 20 minutes or until you request a new one. If you did not request a sign-in, just ignore this e-mail.';

// limits (system/library/formguard.php)
$_['ac_formguard_rejected']  = 'Request rejected.';
$_['ac_formguard_limit']     = 'Too many attempts. Please try again a little later.';
$_['ac_otp_limit']           = 'Code limit: %d per hour and %d per day. You can get the next one in %s.';
$_['ac_unit_min']            = 'min';
$_['ac_unit_hour']           = 'h';

// note under the field at checkout (checkout/checkout → catalog/view/js/checkout.js)
$_['ac_ca_login_title']      = 'This e-mail is already registered';
$_['ac_ca_login_text']       = 'Sign in with a code from your e-mail — we will fill in your details and delivery address.';
$_['ac_ca_login_found_text'] = 'Looks like you already have an account. We will send a code to %s — sign in and your details will be filled in.';
$_['ac_ca_login_btn']        = 'Get a code by e-mail';
$_['ac_ca_guest']            = 'Continue without signing in';
$_['ac_ca_suggest_title']    = 'This is already your third order';
$_['ac_ca_suggest_found']    = 'Create an account in one click — we will keep your order history and address. We will send the code to %s.';
$_['ac_ca_suggest_typed']    = 'Create an account in one click — we will keep your order history and address. We will send the code to the e-mail you entered.';
$_['ac_ca_suggest_none']     = 'Enter your e-mail below — we will create an account from your orders and remember the delivery address.';
$_['ac_ca_create_btn']       = 'Create an account with a code';
$_['ac_ca_send_create']      = 'Send the code and create';
$_['ac_ca_other_email']      = 'Use another e-mail';
$_['ac_ca_later']            = 'Not now';
$_['ac_ca_code_title']       = 'Code from the e-mail';
$_['ac_ca_code_sent']        = 'The code has been sent to %s';
$_['ac_ca_code_label']       = '6 digits from the e-mail';
$_['ac_ca_code_btn']         = 'Confirm';
$_['ac_ca_resend']           = 'Send again';
$_['ac_ca_resend_in']        = 'Send again in %s';
$_['ac_ca_need_email']       = 'Enter your e-mail — the code will be sent to it.';
$_['ac_ca_need_code']        = 'Enter the 6-digit code from the e-mail.';
$_['ac_ca_failed']           = 'No connection to the server. Please try again.';
