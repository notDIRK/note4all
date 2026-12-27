<?php

declare(strict_types=1);

namespace OCA\Note4All\Controller;

use OCA\Note4All\Http\OnlineResponse;
use OCA\Note4All\Service\Origins;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\Response;
use OCP\IL10N;
use OCP\IRequest;

/**
 * The formatted editor of the online view (0.5): its script and style, files of the app (built from editor-build/,
 * licences in online/editor.js.LICENSES.txt). The page loads them only when a note is edited; its policy allows
 * exactly these two URLs. The same for everyone (no user data); not on the notes address.
 * Also the network view's script (0.6 B36, online/graph.js, no build step), loaded only when that view is opened.
 */
class EditorAssetController extends Controller {
	private const FILES = ['editor.js' => 'text/javascript; charset=utf-8', 'editor.css' => 'text/css; charset=utf-8',
		'graph.js' => 'text/javascript; charset=utf-8'];

	public function __construct(string $appName, IRequest $request, private Origins $origins) {
		parent::__construct($appName, $request);
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function script(): Response {
		return $this->file('editor.js');
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function style(): Response {
		return $this->file('editor.css');
	}

	#[PublicPage]
	#[NoCSRFRequired]
	public function graph(): Response {
		return $this->file('graph.js');
	}

	/** The page's policy for the editor: its script and style, and the note's images (attachments, as in the note view). */
	public static function policy(Origins $o): array {
		return ['script' => $o->app('online/editor.js'), 'graph' => $o->app('online/graph.js'), 'style' => $o->app('online/editor.css'), 'img' => $o->app('online/res/')];
	}

	/** Texts of the editor (online.js passes them to editor.js). */
	public static function texts(IL10N $l): array {
		$kept = $l->t('Kept exactly as written: the editor could not save this part unchanged.');
		$ref = $l->t('Kept exactly as written: it refers to other parts of the note (footnote or reference link).');
		return [
			'toolbar' => $l->t('Formatting'), 'toolbarCtx' => $l->t('Table and image'),
			'h1' => $l->t('Heading 1'), 'h2' => $l->t('Heading 2'), 'h3' => $l->t('Heading 3'),
			'bold' => $l->t('Bold'), 'italic' => $l->t('Italic'), 'underline' => $l->t('Underline'), 'strike' => $l->t('Strikethrough'),
			'mark' => $l->t('Highlight'), 'bullet' => $l->t('Bulleted list'), 'numbered' => $l->t('Numbered list'), 'checklist' => $l->t('Checklist'),
			'outdent' => $l->t('Decrease indent'), 'indent' => $l->t('Increase indent'), 'quote' => $l->t('Quote'), 'code' => $l->t('Code'),
			'table' => $l->t('Insert table'), 'link' => $l->t('Link'), 'hr' => $l->t('Horizontal line'), 'attach' => $l->t('Attach file'),
			'undo' => $l->t('Undo'), 'redo' => $l->t('Redo'),
			// B28/B31 (0.6): the ribbon
			'ribbon' => $l->t('Ribbon'), 'tStart' => $l->t('Start'), 'tInsert' => $l->t('Insert'), 'tView' => $l->t('View'), 'tNote' => $l->t('Note'),
			'tTable' => $l->t('Table'), 'tImage' => $l->t('Picture'), 'gFont' => $l->t('Font'), 'gPara' => $l->t('Paragraph'), 'gLists' => $l->t('Lists'),
			'clear' => $l->t('Clear formatting'), 'noteLink' => $l->t('Link to a note'), 'codeBlock' => $l->t('Code block'), 'tableShort' => $l->t('Table'),
			'rbLayout' => $l->t('Ribbon layout'), 'rbSimple' => $l->t('Simplified'), 'rbClassic' => $l->t('Classic'),
			'rbCollapse' => $l->t('Collapse the ribbon'), 'rbPin' => $l->t('Show the ribbon'), 'quick' => $l->t('Quick access'), 'keyTips' => $l->t('Key tips of the ribbon'), 'kCtrl' => $l->t('Ctrl'),
			'rowAdd' => $l->t('Add row'), 'colAdd' => $l->t('Add column'), 'rowDel' => $l->t('Delete row'), 'colDel' => $l->t('Delete column'),
			'tableDel' => $l->t('Delete table'), 'imgSize' => $l->t('Image size'), 'imgOrig' => $l->t('Original size'),
			'ok' => $l->t('OK'), 'cancel' => $l->t('Cancel'), 'done' => $l->t('Apply'), 'linkRemove' => $l->t('Remove link'),
			'linkUrl' => $l->t('Address'), 'linkText' => $l->t('Text'),
			'linkNote' => $l->t('Or link to a note'), 'noteSearch' => $l->t('Notes found'), 'noteSearchPh' => $l->t('Type part of its title'),
			'noteNone' => $l->t('No note with this title.'), 'untitled' => $l->t('(untitled)'),
			'linkBad' => $l->t('Only web addresses (https://…), e-mail (mailto:…) and links to notes (:/…).'),
			'image' => $l->t('image'), 'resize' => $l->t('Drag to resize'),
			'protected' => $l->t('Protected part'), 'editSource' => $l->t('Edit source'), 'sourceOf' => $l->t('Markdown of this part'),
			'editingSource' => $l->t('Markdown of this part – saved exactly as you write it.'),
			'why_lossy' => $kept, 'why_split' => $kept, 'why_error' => $kept, 'why_context' => $ref, 'why_note-context' => $ref,
			'why_math' => $l->t('Formula: kept exactly as written.'), 'why_mermaid' => $l->t('Diagram (Mermaid): kept exactly as written.'),
			'why_html' => $l->t('HTML: kept exactly as written.'), 'why_fm' => $l->t('Front matter: kept exactly as written.'),
			'math' => $l->t('Formula'), 'mermaid' => $l->t('Diagram (Mermaid)'), 'fm' => $l->t('Front matter'),
			// the page around the editor
			'modeGroup' => $l->t('Editor'), 'modeWys' => $l->t('Formatted'), 'modeMd' => $l->t('Markdown'),
			'modeWysT' => $l->t('Formatted: edit the note as in a word processor'),
			'modeMdT' => $l->t('Markdown: the plain text with its formatting marks (# heading, **bold**), for advanced users'),
			'body' => $l->t('Note text'),
			'mdOnly' => $l->t('This note is edited as Markdown: the formatted editor could not show it without changing it. Nothing was changed.'),
			'tooLarge' => $l->t('This note is too large for the formatted editor; it is edited as Markdown.'),
			'loadFail' => $l->t('The formatted editor could not be loaded; the note is edited as Markdown.'),
			'loading' => $l->t('Loading the editor …'),
			'protNote' => $l->t('Parts with a dashed frame are kept exactly as written; “Edit source” changes them as Markdown.'),
			'view' => $l->t('View'), 'viewT' => $l->t('View settings'),
			'viewHint' => $l->t('Only how notes look here – the notes themselves do not change.'),
			'lh' => $l->t('Line spacing'), 'fs' => $l->t('Font size'), 'ff' => $l->t('Font'), 'w' => $l->t('Text width'),
			'lh_s' => $l->t('Tight'), 'lh_m' => $l->t('Normal'), 'lh_l' => $l->t('Relaxed'), 'lh_xl' => $l->t('Very relaxed'),
			'fs_s' => $l->t('Small'), 'fs_m' => $l->t('Normal'), 'fs_l' => $l->t('Large'), 'fs_xl' => $l->t('Extra large'),
			'ff_sans' => $l->t('Sans serif'), 'ff_serif' => $l->t('Serif'), 'ff_mono' => $l->t('Monospace'),
			'w_narrow' => $l->t('Narrow'), 'w_normal' => $l->t('Medium'), 'w_wide' => $l->t('Wide'), 'w_full' => $l->t('Full'),
			'close' => $l->t('Close'),
		];
	}

	private function file(string $name): Response {
		if ($this->origins->onNotes()) {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		$data = (string)@file_get_contents(__DIR__ . '/../../online/' . $name);
		if ($data === '') {
			return OnlineResponse::text(Http::STATUS_NOT_FOUND, 'Not found');
		}
		return new OnlineResponse($data, self::FILES[$name], "default-src 'none'; frame-ancestors 'none'");
	}
}
