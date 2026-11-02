<?php
declare(strict_types=1);

test(
	'markdown: paragraphs and line breaks',
	function () {
		$html = Ptv_Markdown::to_html( "Eka rivi\ntoka rivi\n\nUusi kappale" );
		assert_same( '<p>Eka rivi<br>toka rivi</p><p>Uusi kappale</p>', $html );
	}
);

test(
	'markdown: headings are shifted down two levels',
	function () {
		assert_same( '<h3>Otsikko</h3>', Ptv_Markdown::to_html( '# Otsikko' ) );
		assert_same( '<h4>Ala</h4>', Ptv_Markdown::to_html( '## Ala' ) );
		assert_same( '<h6>Deep</h6>', Ptv_Markdown::to_html( '###### Deep' ) );
	}
);

test(
	'markdown: unordered and ordered lists',
	function () {
		assert_same( '<ul><li>a</li><li>b</li></ul>', Ptv_Markdown::to_html( "- a\n* b" ) );
		assert_same( '<ol><li>yksi</li><li>kaksi</li></ol>', Ptv_Markdown::to_html( "1. yksi\n2. kaksi" ) );
		assert_same( '<p>Teksti</p><ul><li>a</li></ul><p>Jälkeen</p>', Ptv_Markdown::to_html( "Teksti\n- a\n\nJälkeen" ) );
	}
);

test(
	'markdown: bold and italic',
	function () {
		assert_same( '<p><strong>vahva</strong> ja <em>kursiivi</em></p>', Ptv_Markdown::to_html( '**vahva** ja *kursiivi*' ) );
		assert_same( '<p>snake_case_word stays</p>', Ptv_Markdown::to_html( 'snake_case_word stays' ) );
	}
);

test(
	'markdown: html is escaped, links and images stay literal',
	function () {
		$html = Ptv_Markdown::to_html( '<script>alert(1)</script> [x](http://e.vil) ![i](http://e.vil/i.png)' );
		assert_not_contains( '<script>', $html );
		assert_contains( '&lt;script&gt;', $html );
		assert_not_contains( '<a ', $html );
		assert_not_contains( '<img', $html );
	}
);

test(
	'markdown: empty and null',
	function () {
		assert_same( '', Ptv_Markdown::to_html( null ) );
		assert_same( '', Ptv_Markdown::to_html( "  \n " ) );
	}
);

test(
	'markdown: empty heading lines are dropped',
	function () {
		assert_same( '<h5>Liitteet:</h5><h5>1. Piirustukset</h5><p>Teksti</p>', Ptv_Markdown::to_html( "### Liitteet:\n### \n### 1. Piirustukset\nTeksti" ) );
		assert_same( '', Ptv_Markdown::to_html( '###' ) );
	}
);

test(
	'markdown: list items separated by blank lines stay in one list',
	function () {
		assert_same( '<ul><li>a</li><li>b</li><li>c</li></ul>', Ptv_Markdown::to_html( "- a\n\n- b\n\n- c" ) );
		assert_same( '<ol><li>yksi</li><li>kaksi</li></ol><p>Jälkeen</p>', Ptv_Markdown::to_html( "1. yksi\n\n2. kaksi\n\nJälkeen" ) );
		assert_same( '<ul><li>a</li></ul><p>Teksti</p><ul><li>b</li></ul>', Ptv_Markdown::to_html( "- a\n\nTeksti\n\n- b" ), 'a paragraph between items ends the list' );
		assert_same( '<ul><li>a</li></ul><ol><li>b</li></ol>', Ptv_Markdown::to_html( "- a\n\n1. b" ), 'changing list type starts a new list' );
	}
);
