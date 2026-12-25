<?php
namespace WPOpenBuilder\Admin;

final class Editor {
	public static function boot(): void {}
	public static function url( int $id ): string {
		return admin_url( 'admin.php?page=wob-editor&id=' . $id ); }
}
