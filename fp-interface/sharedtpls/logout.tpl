{include file="shared:errorlist.tpl" escape_messages=true}

<form id="logout" method="post" action="{$smarty.const.BLOG_BASEURL|escape:'html'}login.php">
	<input type="hidden" name="do" value="logout">
	<input type="hidden" name="logout_token" value="{$logout_token|escape:'html'}">

	<div class="buttonbar">
		<input type="submit" value="{$lang.admin.general.logout|escape:'html'}">
		<a href="{$smarty.const.BLOG_BASEURL|escape:'html'}admin.php">{$lang.login.success.opt2|escape:'html'}</a>
	</div>
</form>
