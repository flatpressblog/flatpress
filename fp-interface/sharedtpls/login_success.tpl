{if !empty($logout_done)}
<p>{$lang.login.success.logout}</p>

<ul>
	<li><a href="{$smarty.const.BLOG_BASEURL|escape:'html'}">{$lang.login.success.opt1}</a></li>
</ul>
{else}
<p>{$lang.login.success.success}</p>
{if isset($redirect)}
<p>{$lang.login.success.redirect}
{/if}

<ul>
	<li><a href="{$smarty.const.BLOG_BASEURL}">
		{$lang.login.success.opt1}
	</a></li>
	<li><a href="{$smarty.const.BLOG_BASEURL}admin.php?p=main">
		{$lang.login.success.opt2}
	</a></li>
	<li><a href="{$smarty.const.BLOG_BASEURL}admin.php?p=entry&amp;action=write">
		{$lang.login.success.opt3}
	</a></li>
</ul>
{/if}
