<h2>{$panelstrings.head}</h2>
{include file="shared:errorlist.tpl"}


{$panelstrings.descr}

{html_form method="post" id="clear-categories"}
	<p><button type="submit" name="clear" value="1">{$panelstrings.clear|escape}</button></p>
{/html_form}

{if !isset($catdefs)}
	{assign var=catdefs value=""}
{/if}
{html_form}
	
		<p>
		<textarea name="content" id="content" rows="20" cols="74">{$catdefs|escape}</textarea><br />
		</p>
	
	
	<div class="buttonbar">

	{html_submit name="save" id="save" value=$panelstrings.submit}
	
	</div>

{/html_form}
