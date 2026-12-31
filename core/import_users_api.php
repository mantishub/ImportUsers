<?php
#
# Copyright (c) 2016 MantisHub
# Licensed under the MIT license
#

use Mantis\Exceptions\ClientException;

require_api( 'email_api.php' );
require_api( 'user_api.php' );

# Column Names
define( 'COLUMN_USER_NAME',     0 );
define( 'COLUMN_REAL_NAME',     1 );
define( 'COLUMN_EMAIL_ADDRESS', 2 );
define( 'COLUMN_ACCESS_LEVEL',  3 );
define( 'COLUMN_PASSWORD',      4 );
define( 'COLUMN_PROTECTED',     5 );
define( 'COLUMN_ENABLED',       6 );

# --------------------
function csv_string_unescape( $p_string ) {
	$t_wo_quotes = preg_replace( '/\A"(.*)"\z/sm', '${1}', $p_string );
	if( $t_wo_quotes !== $p_string ) {
		$t_wo_quotes = str_replace( '""', '"', $t_wo_quotes );
	}

	return $t_wo_quotes;
}

# --------------------
function read_csv_file( $p_filename ) {
	$t_regexp = '/\G((?:[^"\r\n]+|"[^"]*")+)[\r|\n]*/sm';
	$t_file_content = file_get_contents( $p_filename );
	preg_match_all( $t_regexp, $t_file_content, $t_file_rows );
	return $t_file_rows[1];
}

# --------------------
function read_csv_row( $p_file_row, $p_separator ) {
	$t_q_sep = preg_quote( $p_separator, '/' );
	$t_regexp = '/\G(?:\A|' . $t_q_sep . ')([^"' . $t_q_sep . ']+|(?:"[^"]*")*)/sm';
	preg_match_all( $t_regexp, $p_file_row, $t_row_element );
	return array_map( 'csv_string_unescape', $t_row_element[1] );
}

# --------------------
function prepare_output( $p_string ) {
	return string_html_specialchars( mb_convert_encoding( $p_string, 'UTF-8', 'ISO-8859-1' ) );
}

# --------------------
function prepare_bool_output( $p_string, $p_default ) {
	$t_value = prepare_output( $p_string );
	$t_value = strtolower( $t_value );

	if( is_blank( $t_value ) ) {
		$t_value = $p_default ? 'true' : 'false';
	}

	if( $t_value == 'on' || $t_value == '1' || $t_value == 't' || $t_value == 'true' || $t_value == 'yes' || $t_value == 'y' ) {
		$t_value = 'true';
	} else {
		$t_value = 'false';
	}

	return $t_value;
}

# --------------------
function csv_user_create(
	$p_username, $p_password, $p_email = '', $p_access_level = null, $p_protected = false,
	$p_enabled = true, $p_realname = '', $p_invite_emails = false, $p_admin_name = '' ) {

	if( is_blank( $p_email ) && OFF == config_get( 'allow_blank_email' ) ) {
		throw new ClientException( 'Email cannot be blank.', ERROR_EMAIL_INVALID );
	}

	email_ensure_valid( $p_email );
	email_ensure_not_disposable( $p_email );

	return user_create(
		$p_username,
		$p_password,
		$p_email,
		$p_access_level,
		$p_protected,
		$p_enabled,
		$p_realname,
		$p_admin_name,
		(bool)$p_enabled && (bool)$p_invite_emails
	);
}

