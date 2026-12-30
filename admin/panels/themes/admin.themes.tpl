{include file="shared:errorlist.tpl"}

<div id="current-theme">
	<h2>{$panelstrings.head1}</h2>
	<img src="{$current_theme.preview}" alt="{$current_theme.name}" height="225" width="300">
		<h3 class="theme-title">
			{$current_theme.title} &#8212; {$current_theme.author|default:$panelstrings.noauthor}
		</h3>

		{$current_theme.description|default:$panelstrings.nodescr}

</div> <!-- end of #current-theme -->

{if $available_themes}

<div id="available-themes">

<h2>{$panelstrings.head2}</h2>
<p>{$panelstrings.descr}</p>


<ul>
{foreach from=$available_themes item=thm}
	<li>
		<h3 class="theme-title"><a href="{$action_url|cmd_link:select:$thm.id}">{$thm.title}</a></h3>
		<a href="{$action_url|cmd_link:select:$thm.id}"><img src="{$thm.preview}" alt="{$thm.name}" height="225" width="300"></a>
		
		<p>{$thm.description|default:$panelstrings.nodescr}</p>

	</li>
{/foreach}
</ul>

</div> <!-- end of #available-themes -->

{/if}
