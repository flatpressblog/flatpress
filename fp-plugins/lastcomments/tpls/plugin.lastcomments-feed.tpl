<?xml version="1.0" encoding="{$fp_config.locale.charset}"?>
{cache id='plugin_lastcomments_feed_rss' ttl=60 group='feeds-lastcomments' vary=$lastcomments_list vary_request=true vary_login=false}
<!--

  _____     _____    _____   ___             ______                     _ 
 |  __ \   / ____|  / ____| |__ \           |  ____|                   | |
 | |__) | | (___   | (___      ) |  ______  | |__      ___    ___    __| |
 |  _  /   \___ \   \___ \    / /  |______| |  __|    / _ \  / _ \  / _` |
 | | \ \   ____) |  ____) |  / /_           | |      |  __/ |  __/ | (_| |
 |_|  \_\ |_____/  |_____/  |____|          |_|       \___|  \___|  \__,_|
                                                                          

The specified file is not intended for direct display in the browser, but solely for the configuration of your newsreader.
To receive my RSS2-feed, enter the address {$rss_link|escape:'html'} in your newsreader.

Visit https://aboutfeeds.com to get started with newsreaders and subscribing. It's free.


-->
<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:dc="http://purl.org/dc/elements/1.1/">
	<channel>
		<title>{$flatpress.title|escape:'html'} » {$dynamic_title|escape:'html'}</title>
		<link>{$smarty.const.BLOG_BASEURL|escape:'html'}</link>

		{if $flatpress.subtitle != ""}

		<description>
			<![CDATA[
			{$flatpress.subtitle|escape:'html'}
			]]>
		</description>
		{/if}

		<copyright>Copyright {'Y'|date}, {$flatpress.author|escape:'html'}</copyright>
		<managingEditor>{$flatpress.email|escape:'html'} ({$flatpress.author|escape:'html'})</managingEditor>
		<language>{$flatpress.lang|escape:'html'}</language>
		<atom:link rel="self" href="{$rss_link|escape:'html'}" type="application/rss+xml" />

		<generator>FlatPress</generator>
			{foreach from=$lastcomments_list item=comment}

			<item>
			{assign var=comm_link value=$comment.link|default:''}
			{if $comm_link == ''}{assign var=comm_link value=$comment.entry|cmnt:comments_link}{/if}

				<title>{$comment.subject|plugin_lastcomments_feed_title|escape:'html'}</title>
				<link>{$comm_link|escape:'html'}#{$comment.id}</link>

				<description>
					<![CDATA[
					{$comment.name|escape:'html'}: {$comment.content|plugin_lastcomments_feed_comment_rss|fix_encoding_issues}
					]]>
				</description>

				<guid isPermaLink="true">{$comm_link|escape:'html'}#{$comment.id}</guid>

				<dc:creator>{$comment.name|escape:'html'}</dc:creator>

				<pubDate>{$comment.date}</pubDate>
			</item>

			{/foreach}
	</channel>
</rss>

{/cache}
