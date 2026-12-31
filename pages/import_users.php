<?php
#
# Copyright (c) 2016 MantisHub
# Licensed under the MIT license
#

use Mantis\Exceptions\ClientException;

require_once( 'core.php' );
require_api( 'category_api.php' );
require_api( 'database_api.php' );
require_api( 'email_api.php' );
require_api( 'session_api.php' );
require_api( 'user_api.php' );
require_api( 'bug_api.php' );

plugin_require_api( 'core/import_users_api.php' );
auth_reauthenticate();
access_ensure_global_level( ADMINISTRATOR );

form_security_validate( 'plugin_import_users_col_set' );

$f_import_token = gpc_get_string( 'import_token' );
$f_separator = gpc_get_string( 'edt_cell_separator' );
$f_invite_emails = gpc_get_bool( 'invite_emails' );

if( !preg_match( '/^[0-9a-f]{32}$/', $f_import_token ) ) {
	throw new ClientException( 'Invalid import token', ERROR_ACCESS_DENIED );
}

$t_session_key = 'plugin_ImportUsers_file_' . $f_import_token;
$t_import_file = session_get( $t_session_key, null );
session_delete( $t_session_key );

if( empty( $t_import_file ) || !is_string( $t_import_file ) ) {
	throw new ClientException( 'Invalid import token', ERROR_ACCESS_DENIED );
}

# Validate the resolved import file path is within the PHP temp directory as defense-in-depth.
# Use upload_tmp_dir when set (it can differ from sys_get_temp_dir on some configurations).
# stripos gives case-insensitive comparison needed on Windows; DIRECTORY_SEPARATOR prevents
# a path like /tmpEvil from matching a prefix of /tmp.
$t_upload_tmp_dir = ini_get( 'upload_tmp_dir' );
$t_temp_dir = realpath( is_blank( $t_upload_tmp_dir ) ? sys_get_temp_dir() : $t_upload_tmp_dir );
$t_real_import_file = realpath( $t_import_file );
if( $t_temp_dir === false
	|| $t_real_import_file === false
	|| stripos( $t_real_import_file, $t_temp_dir . DIRECTORY_SEPARATOR ) !== 0 ) {
	throw new ClientException( 'Invalid import file path', ERROR_ACCESS_DENIED );
}

try {
	$t_file_content = read_csv_file( $t_real_import_file );
} finally {
	if( is_file( $t_real_import_file ) ) {
		@unlink( $t_real_import_file );
	}
}

layout_page_header( plugin_lang_get( 'import_users' ) );
layout_page_begin();

$t_columns_lables = array();
$users_info = array();

# Display first file lines
$t_first_run = true;

# Import status
$status = array();

$error_message = array();

foreach( $t_file_content as &$t_file_line ) {
	# Ignore columns labels
	if( $t_first_run ) {
		$t_first_run = false;

		foreach( read_csv_row ( $t_file_line, $f_separator ) as $t_element ) {
			$t_columns_lables[] = trim( $t_element );
		}

		continue;
	} else {
		$users_info = array ();
		foreach( read_csv_row ( $t_file_line, $f_separator ) as $t_element ) {
			$users_info[] = trim( $t_element );
		}

		# default access_level
		$users_info[COLUMN_ACCESS_LEVEL] = strtolower( $users_info[COLUMN_ACCESS_LEVEL] );
		$users_info[COLUMN_ACCESS_LEVEL] = MantisEnum::getValue( config_get( 'access_levels_enum_string' ), $users_info[COLUMN_ACCESS_LEVEL] );
		if( is_blank( $users_info[COLUMN_ACCESS_LEVEL] ) ) {
			$users_info[COLUMN_ACCESS_LEVEL] = REPORTER;
		}

		# default protected and convert to boolean
		$users_info[COLUMN_PROTECTED] = prepare_bool_output( $users_info[COLUMN_PROTECTED], false );
		$users_info[COLUMN_PROTECTED] = $users_info[COLUMN_PROTECTED] == 'true';

		# default enabled and convert to boolean
		$users_info[COLUMN_ENABLED] = prepare_bool_output( $users_info[COLUMN_ENABLED], true );
		$users_info[COLUMN_ENABLED] = $users_info[COLUMN_ENABLED] == 'true';

		# error message
		if( !user_is_name_valid( $users_info[COLUMN_USER_NAME] ) ) {
			$error_message[] = plugin_lang_get( 'username_vaild_error' );
		}

		if( !user_is_name_unique( $users_info[COLUMN_USER_NAME] ) ) {
			$error_message[] = plugin_lang_get( 'username_unique_error' );
		}

		if( is_blank( $users_info[COLUMN_EMAIL_ADDRESS] ) ) {
			if( OFF == config_get( 'allow_blank_email' ) ) {
				$error_message[] = plugin_lang_get( 'email_vaild_error' );
			}
		} else {
			if( !email_is_valid( $users_info[COLUMN_EMAIL_ADDRESS] ) || email_is_disposable( $users_info[COLUMN_EMAIL_ADDRESS] ) ) {
				$error_message[] = plugin_lang_get( 'email_vaild_error' );
			}

			if( !user_is_email_unique( $users_info[COLUMN_EMAIL_ADDRESS] ) ) {
				$error_message[] = plugin_lang_get( 'email_unique_error' );
			}
		}

		if ( is_blank( $users_info[COLUMN_PASSWORD] ) ) {
			$users_info[COLUMN_PASSWORD] = auth_generate_random_password();
		}

		if( !empty( $error_message ) ) {
			$status [] = $error_message;
			$error_message = array();
		} else {
			csv_user_create(
				$users_info[COLUMN_USER_NAME], $users_info[COLUMN_PASSWORD], $users_info[COLUMN_EMAIL_ADDRESS],
				$users_info[COLUMN_ACCESS_LEVEL], $users_info[COLUMN_PROTECTED], $users_info[COLUMN_ENABLED],
				$users_info[COLUMN_REAL_NAME], $f_invite_emails, user_get_name( auth_get_current_user_id() ) );

			$status[] = plugin_lang_get( 'import_success' );
		}
	}
}

form_security_purge( 'plugin_import_users_col_set' );
?>

<div class="col-md-12 col-xs-12">

	<div class="space-10"></div>
	<div class="form-container">

	<div class="widget-box widget-color-blue2">
		<div class="widget-header widget-header-small">
			<h4 class="widget-title lighter">
			<?php echo 'Import Status'?>
			</h4>
		</div>

        <div class="widget-body">
			<div class="widget-main no-padding">
				<div class="table-responsive">

<table class="table table-striped table-bordered table-condensed table-hover">	
	<tr class="row-category">
	<?php
	// Write columns labels
	foreach( $t_columns_lables as $columns ) {
		echo '<td>' . prepare_output( $columns ) . '</td>';
	}
	echo '<td>', plugin_lang_get( 'import_status' ), '</td>';
	?>
	</tr>

<?php
// Display file lines
$t_column_count = count( $t_columns_lables ) + 1;
$firstline_skip = true;
$t_display_max = 20;
$i = -2;

foreach( $t_file_content as &$t_file_line ) {

	$i++;

	// Ignore columns labels
	if( $firstline_skip ) {
		$firstline_skip = false;
		continue;
	}

	// Still more lines (add "...")
	if( --$t_display_max < 0 ) {
		echo str_repeat( '<td>&hellip;</td>', $t_column_count );
		echo '</tr>';
		break;
	} else {
		$t_skip_row = false;
		$t_first_column = true;

		// Write values
		foreach( read_csv_row( $t_file_line, $f_separator ) as $t_key => $t_element ) {
			if( $t_key == COLUMN_USER_NAME && is_blank( $t_element ) ) {
				$t_skip_row = true;
			}

			if( $t_skip_row ) {
				continue;
			}

			if( $t_first_column ) {
				$t_first_column = false;
				echo '<tr>';
			}

			if( $t_key == COLUMN_PASSWORD ) {
				if( is_blank( $t_element ) ) {
					echo '<td><font color="green">' . plugin_lang_get( 'auto_generate' ) . '</font></td>';
				} else {
					echo '<td>********</td>';
				}
				continue;
			}

			if( $t_key == COLUMN_PROTECTED ) {
				if( is_blank( $t_element ) ) {
					echo '<td><font color="green">false</font></td>';
				} else {
					echo '<td>' . prepare_bool_output( $t_element, false ) . '</td>';
				}
				continue;
			}

			if( $t_key == COLUMN_ENABLED ) {
				if( is_blank( $t_element ) ) {
					echo '<td><font color="green">true</font></td>';
				} else {
					echo '<td>' . prepare_bool_output( $t_element, true ) . '</td>';
				}
				continue;
			}

			echo '<td>' . prepare_output( $t_element ) . '</td>';
		}
	}

	if( $t_skip_row ) {
		continue;
	}

	if( $i >= 0 ) {
		if( $status[$i] == 'success' ) {
			echo '<td><font color="green">' . prepare_output( $status[$i] ) . '</font></td>';
		} else {
			echo '<td>';
			foreach( $status[$i] as $err ) {
				echo '<font color="red">'. prepare_output( $err ) . '</font><br/>';
			}
			echo '</td>';
	    }
	}
	echo '</tr>';
}
?>
</table>
				</div>
      		</div>
	  	</div>
	</div> 
	<br />
	<a class="btn btn-primary btn-sm btn-white btn-round" href="manage_user_page.php">
		<?php echo lang_get( 'manage_users_link' ) ?>
	</a>
	<a class="btn btn-primary btn-sm btn-white btn-round" href="<?php echo plugin_page( 'import_users_page_init' ) ?>">
		<?php echo plugin_lang_get( 'import_more_link' ) ?>
	</a>
	</div>
</div>
<?php
layout_page_end( __FILE__ );
