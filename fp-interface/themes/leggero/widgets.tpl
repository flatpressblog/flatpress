		
		<div id="column">
		
		{widgets pos=right}
			{if ($subject|default:''|trim) != '' || ($content|default:''|trim) != ''}
				<div id="{$id}">
					{if ($subject|default:''|trim) != ''}<h3 class="widget-title">{$subject}</h3>{/if}
					{$content}
				</div>
			{/if}
		{/widgets}
		
		{widgets pos=left}
			{if ($subject|default:''|trim) != '' || ($content|default:''|trim) != ''}
				<div id="{$id}">
					{if ($subject|default:''|trim) != ''}<h3 class="widget-title">{$subject}</h3>{/if}
					{$content}
				</div>
			{/if}
		{/widgets}

		
		</div>

