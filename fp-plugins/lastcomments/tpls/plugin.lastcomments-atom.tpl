<?xml version="1.0" encoding="{$fp_config.locale.charset}"?>
{cache id='plugin_lastcomments_feed_atom' ttl=60 group='feeds-lastcomments' vary=$lastcomments_list vary_request=true vary_login=false}
<!--

             _                                  ______                     _ 
     /\     | |                                |  ____|                   | |
    /  \    | |_    ___    _ __ ___    ______  | |__      ___    ___    __| |
   / /\ \   | __|  / _ \  | '_ ` _ \  |______| |  __|    / _ \  / _ \  / _` |
  / ____ \  | |_  | (_) | | | | | | |          | |      |  __/ |  __/ | (_| |
 /_/    \_\  \__|  \___/  |_| |_| |_|          |_|       \___|  \___|  \__,_|


The specified file is not intended for direct display in the browser, but solely for the configuration of your newsreader.
To receive my Atom-feed, enter the address {$atom_link|escape:'html'} in your newsreader.

Visit https://aboutfeeds.com to get started with newsreaders and subscribing. It's free.


-->
<feed xmlns="http://www.w3.org/2005/Atom">
	<title>{$flatpress.title|escape:'html'} » {$dynamic_title|escape:'html'}</title>
	<link href="{$smarty.const.BLOG_BASEURL|escape:'html'}" rel="alternate" />
	<link href="{$atom_link|escape:'html'}" rel="self" type="application/atom+xml" />
	<generator uri="https://www.flatpress.org" version="{$smarty.const.SYSTEM_VER}">FlatPress</generator>
	<rights>{$flatpress.author|escape:'html'} {'Y'|date}</rights>
	<updated>{$smarty.now|date_rfc3339}</updated>
	<author>
		<name>{$flatpress.author|escape:'html'}</name>
		<email>{$flatpress.email|escape:'html'}</email>
	</author>
	<id>{$smarty.const.BLOG_BASEURL|escape:'html'}</id>

	{if $flatpress.subtitle != ""}

	<subtitle>
		<![CDATA[
		{$flatpress.subtitle|wp_specialchars}
		]]>
	</subtitle>
	{/if}

	{foreach from=$lastcomments_list item=comment}

	<entry>
		<title>{$comment.subject|plugin_lastcomments_feed_title|escape:"html"}</title>
		{assign var=comm_link value=$comment.link|default:''}
		{if $comm_link == ''}{assign var=comm_link value=$comment.entry|cmnt:comments_link}{/if}

		<link href="{$comm_link|escape:'html'}#{$comment.id}" />
		<id>{$comm_link|escape:'html'}#{$comment.id}</id>
		<published>{$comment.date|date_format:"%Y-%m-%dT%H:%M:%SZ"}</published>
		<updated>{$comment.date|date_format:"%Y-%m-%dT%H:%M:%SZ"}</updated>
		<summary type="xhtml">
			<div xmlns="http://www.w3.org/1999/xhtml">
				<![CDATA[
				{$comment.name|escape:"html"}: {$comment.content|plugin_lastcomments_feed_comment_atom|escape:"html"|fix_encoding_issues}
				]]>
			</div>
		</summary>
		<author>
			<name>{$comment.name|escape:'html'}</name>

			{if $comment.email != ""}

			<email>{$comment.email|escape:'html'}</email>
			{/if}

			{if $comment.url != ""}

			<uri>{$comment.url|escape:'html'}</uri>
			{/if}

		</author>
	</entry>

	{/foreach}
</feed>

{/cache}
