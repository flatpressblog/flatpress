<?php

/**
 * category management panel
 *
 * Type:     
 * Name:     
 * Date:     
 * Purpose:  
 * Input:
 *         
 * @author NoWhereMan <real_nowhereman at users dot sf dot com>
 *
 */


	class admin_entry_cats extends AdminPanelAction {

		var $events = array('save', 'clear');


		function main() {

			if (file_exists(CONTENT_DIR . 'categories.txt')) {
				$cats = io_load_file(CONTENT_DIR . 'categories.txt');
				$this->smarty->assign('catdefs', $cats);
			}

			do_action('update_categories', true);

			return 0;

		}


		function onclear() {
			// The admin dispatcher checks $_REQUEST. Require the nonce in the POST body too.
			$nonce = $_POST ['_wpnonce'] ?? null;
			if (($_SERVER ['REQUEST_METHOD'] ?? '') !== 'POST' || ($_POST ['clear'] ?? '') !== '1' || isset($_POST ['save']) || !is_string($nonce) || !wp_verify_nonce($nonce, 'admin_entry_cats')) {
				$this->smarty->assign('success', -2);
				return PANEL_REDIRECT_CURRENT;
			}

			$cleared = fs_delete(CONTENT_DIR . 'categories_encoded.dat') && fs_delete(CONTENT_DIR . 'categories.txt');
			$this->smarty->assign('success', $cleared ? 2 : -2);

			return PANEL_REDIRECT_CURRENT;
		}


		function onsave() {

			$str = stripslashes(trim( @$_POST ['content']));
			$str = strip_tags($str);
			$str = preg_replace('/on\w+="[^"]*"/i', '', $str);
			$str = preg_replace('/javascript:/i', '', $str);

			if ($str) {
				//$success = io_write_file(CONTENT_DIR . 'categories.txt', $str);
				$success = entry_categories_encode($str);

				$ret = 1 ;
				if ($success <= 0) {
					if ($success == -1) {
						$ret = -3;
					} elseif ($success == 0) {
						$ret = -1;
					}
				} else { 
					$success = io_write_file(CONTENT_DIR . 'categories.txt', $str) ? -1 : 1;
				}

				$this->smarty->assign('success', $ret);

			} else {
				$this->smarty->assign('success', -1 );
			}

			return PANEL_REDIRECT_CURRENT;

		}

	}
?>
