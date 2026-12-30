<?php

/**
 * Before You Launch, for Bludit.
 * Reads pages and settings and names what visitors would trip over.
 * It changes nothing and asks nothing of any other server.
 */
class pluginBeforeYouLaunch extends Plugin
{
	const SHOWN = 10;

	private $found = array();
	private $places = array();
	private $keys = array();

	public function init()
	{
		$this->dbFields = array();
		$this->formButtons = false;
	}

	public function adminSidebar()
	{
		if (!checkRole(array('admin'), false)) {
			return '';
		}
		return '<a class="nav-link" href="' . HTML_PATH_ADMIN_ROOT . 'plugin/' . $this->className() . '"><span class="fa fa-check-square-o"></span>' . $this->e($this->name()) . '</a>';
	}

	public function adminController()
	{
		global $layout;
		checkRole(array('admin'));
		$layout['title'] = $this->name() . ' - ' . $layout['title'];
	}

	public function adminView()
	{
		$found = $this->look();
		$count = array('mend' => 0, 'look' => 0, 'fine' => 0);
		foreach ($found as $row) {
			$count[$row['level']]++;
		}
		$style = array('mend' => array('badge-danger', 'Mend'), 'look' => array('badge-warning', 'Look'), 'fine' => array('badge-success', 'Fine'));

		$html = Bootstrap::pageTitle(array('title' => $this->name(), 'icon' => 'check-square-o'));
		$html .= '<p id="byl-count">' . ($count['mend'] ? '<b>' . $count['mend'] . ' to mend</b> before visitors come' : '<b>Nothing to mend</b>') . ', ' . $count['look'] . ' to look at yourself, ' . $count['fine'] . ' fine.</p>';
		$html .= '<table class="table" id="byl"><tbody>';
		foreach ($found as $row) {
			$html .= '<tr class="byl-' . $row['level'] . '"><td class="align-top" style="width:5em"><span class="badge ' . $style[$row['level']][0] . '">' . $style[$row['level']][1] . '</span></td>';
			$html .= '<td class="align-top" style="overflow-wrap:anywhere"><b>' . $this->e($row['check']) . '</b>: ' . $this->e($row['found']);
			if ($row['mend']) {
				$html .= ' <span class="text-muted">' . $row['mend'] . '</span>';
			}
			if ($row['where']) {
				$html .= '<ul class="mb-0">';
				foreach (array_slice($row['where'], 0, self::SHOWN) as $place) {
					$html .= '<li><a href="' . $this->e($place['url']) . '">' . $this->e($place['title']) . '</a>' . ($place['note'] !== '' ? ' ' . $this->e($place['note']) : '') . '</li>';
				}
				if (count($row['where']) > self::SHOWN) {
					$html .= '<li>and ' . (count($row['where']) - self::SHOWN) . ' more</li>';
				}
				$html .= '</ul>';
			}
			$html .= '</td></tr>';
		}
		$html .= '</tbody></table>';
		return $html . '<p class="text-muted">It read what is published on this site and changed nothing. Links to other sites and the files of your theme are not looked at.</p>';
	}

	public function form()
	{
		return '<p><a class="btn btn-primary btn-sm" href="' . HTML_PATH_ADMIN_ROOT . 'plugin/' . $this->className() . '">Look at this site</a></p>';
	}

	// ------------------------------------------------------------------ checks

	public function look()
	{
		$this->found = $this->places = $this->keys = array();
		$this->leftovers();
		$this->pages();
		$this->settings();
		$this->plugins();
		$order = array('mend' => 0, 'look' => 1, 'fine' => 2);
		$rows = array();
		foreach ($order as $level => $n) {
			foreach ($this->found as $row) {
				if ($row['level'] === $level) {
					$rows[] = $row;
				}
			}
		}
		return $rows;
	}

	// What the installer of Bludit wrote, and nobody replaced
	private function leftovers()
	{
		global $site;
		$general = array('title' => 'Settings, General', 'url' => HTML_PATH_ADMIN_ROOT . 'settings', 'note' => '');
		$social = array('title' => 'Settings, Social networks', 'url' => HTML_PATH_ADMIN_ROOT . 'settings', 'note' => '');
		$where = array();
		if (trim($this->plain($site->title())) === 'BLUDIT') {
			$where[] = array('note' => 'site title: BLUDIT') + $general;
		}
		foreach (array('slogan' => 'welcome-to-bludit', 'description' => 'congratulations-you-have-successfully-installed-your-bludit') as $field => $word) {
			if ($this->fromInstaller($word, $site->getField($field))) {
				$where[] = array('note' => 'site ' . $field . ': ' . $this->short($site->getField($field))) + $general;
			}
		}
		foreach (array('twitter', 'facebook', 'github') as $network) {
			if (preg_match('#^https?://(www\.)?(twitter\.com|x\.com|facebook\.com|github\.com)/bludit(cms)?/?$#i', $this->plain($site->getField($network)))) {
				$where[] = array('note' => 'your ' . $network . ' link leads to the makers of Bludit') + $social;
			}
		}
		$about = $this->plugin('pluginAbout');
		if ($about && $this->fromInstaller('this-is-a-brief-description-of-yourself-our-your-site', $about->getValue('text'))) {
			$where[] = array('title' => 'Plugin About', 'url' => HTML_PATH_ADMIN_ROOT . 'configure-plugin/pluginAbout', 'note' => 'its text is the example');
		}
		foreach ($this->visible() as $key => $page) {
			for ($i = 1; $i <= 4; $i++) {
				if ($this->fromInstaller('example-page-' . $i . '-content', $page->contentRaw())) {
					$where[] = array('note' => 'an example page, never changed') + $this->place($page);
				}
			}
		}
		$this->say($where ? 'mend' : 'fine', 'Left by the installer', $where ? 'visitors see text that Bludit wrote for you' : 'nothing', '', $where);
	}

	private function pages()
	{
		$titles = array();
		foreach ($this->visible() as $key => $page) {
			$place = $this->place($page);
			$html = (string) $page->content();
			if (trim(strip_tags($html, '<img><iframe><video><audio><embed><object><form><script>')) === '' && !$page->coverImage()) {
				$this->places['empty'][] = $place;
			}
			if (preg_match('/\b(lorem ipsum|dolor sit amet)\b/i', strip_tags($html))) {
				$this->places['filler'][] = $place;
			}
			if ($page->noindex()) {
				$this->places['noindex'][] = $place;
			}
			$titles[mb_strtolower(trim($this->plain($page->title())))][] = $place;
			$this->links($html, $page, $place);
			$cover = $page->coverImage();
			if ($cover) {
				$this->address($cover, $page, $place, 'cover picture ');
			}
		}
		foreach ($titles as $title => $same) {
			if (count($same) > 1) {
				$this->places['same'][] = array('note' => count($same) . ' pages have this title') + $same[0];
			}
		}
		$words = array(
			'links' => array('mend', 'Links to pages', 'lead where a visitor gets a 404', 'none that breaks'),
			'files' => array('mend', 'Pictures and files', 'are used and are not there', 'all there'),
			'test' => array('mend', 'Test addresses', 'stand in your pages, and work on your own computer only', 'none'),
			'filler' => array('mend', 'Filler text', 'is still there', 'none'),
			'empty' => array('mend', 'Empty pages', 'are public', 'none'),
			'plain' => array('look', 'Without https', 'pictures or files that a browser may block on a safe page', ''),
			'same' => array('look', 'Same title', 'so nobody can tell these apart in search results', ''),
			'noindex' => array('look', 'Hidden from search engines', 'right for some pages, wrong for one that people should find', ''),
			'alt' => array('look', 'Pictures without alt text', 'right for decoration, wrong for a picture that says something', ''),
		);
		foreach ($words as $kind => $w) {
			if (!empty($this->places[$kind])) {
				$this->say($w[0], $w[1], $w[2], '', $this->places[$kind]);
			} elseif ($w[3]) {
				$this->say('fine', $w[1], $w[3]);
			}
		}
	}

	private function links($html, $page, $place)
	{
		if (trim($html) === '') {
			return;
		}
		$old = libxml_use_internal_errors(true);
		$doc = new DOMDocument();
		$doc->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>', LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($old);
		$seen = array();
		$bare = 0;
		foreach (array('a' => 'href', 'img' => 'src', 'source' => 'src', 'video' => 'src', 'audio' => 'src') as $tag => $attribute) {
			foreach ($doc->getElementsByTagName($tag) as $node) {
				$address = trim($node->getAttribute($attribute));
				if ($address !== '' && !isset($seen[$address])) {
					$seen[$address] = true;
					$this->address($address, $page, $place, $tag === 'a' ? '' : 'picture or file ', $tag !== 'a');
				}
				if ($tag === 'img' && !$node->hasAttribute('alt')) {
					$bare++;
				} elseif ($tag === 'img' && trim($node->getAttribute('alt')) === '') {
					$bare++;
				}
			}
		}
		if ($bare) {
			$this->places['alt'][] = array('note' => $bare . ($bare === 1 ? ' picture' : ' pictures')) + $place;
		}
	}

	// One address that stands in a page: is it ours, and does it lead anywhere?
	private function address($address, $page, $place, $what = '', $loads = true)
	{
		global $site;
		if ($address[0] === '#' || preg_match('#^(?!https?:)[a-z][a-z0-9+.-]*:#i', $address)) {
			return;
		}
		$own = strtolower((string) parse_url($site->url(), PHP_URL_HOST));
		if (preg_match('#^(https?:)?//#i', $address)) {
			$host = strtolower((string) parse_url(strpos($address, '//') === 0 ? 'http:' . $address : $address, PHP_URL_HOST));
			if ($this->isTestHost($host) && !$this->isTestHost($own)) {
				$this->places['test'][] = array('note' => $what . $address) + $place;
				return;
			}
			if ($loads && $site->isHTTPS() && stripos($address, 'http://') === 0) {
				$this->places['plain'][] = array('note' => $address) + $place;
			}
			if (preg_replace('/^www\./', '', $host) !== preg_replace('/^www\./', '', $own)) {
				return;
			}
			$path = (string) parse_url(strpos($address, '//') === 0 ? 'http:' . $address : $address, PHP_URL_PATH);
		} else {
			$path = preg_replace('/[?#].*$/', '', $address);
			if ($path === '') {
				return;
			}
			if ($path[0] !== '/') {
				$base = (string) parse_url($page->permalink(), PHP_URL_PATH);
				$path = substr($base, 0, strrpos($base, '/') + 1) . $path;
			}
		}
		$path = $this->tidy(rawurldecode($path));
		if (strpos($path, HTML_PATH_ROOT) !== 0) {
			return;
		}
		$rest = substr($path, strlen(HTML_PATH_ROOT));
		if ($rest === '' || $rest === false || file_exists(PATH_ROOT . $rest)) {
			return;
		}
		if (strpos($rest, 'bl-content/') === 0) {
			$this->places['files'][] = array('note' => $what . $address) + $place;
			return;
		}
		if ($wrong = $this->wrongWith('/' . $rest)) {
			$this->places['links'][] = array('note' => 'leads to ' . $wrong . ' (' . $address . ')') + $place;
		}
	}

	// What stands at this path, by the same rules as Bludit's own addresses. Null: fine, or not ours to judge.
	private function wrongWith($path)
	{
		global $site, $pages, $tags, $categories;
		$filters = array('tag' => $site->uriFilters('tag'), 'category' => $site->uriFilters('category'));
		foreach ($filters as $kind => $filter) {
			if ($filter && $filter !== '/' && strpos($path, $filter) === 0) {
				$key = rtrim(substr($path, strlen($filter)), '/');
				$list = $kind === 'tag' ? $tags : $categories;
				if (!$list->exists($key)) {
					return 'a ' . $kind . ' that is not there';
				}
				return empty($list->db[$key]['list']) ? 'a ' . $kind . ' without pages' : null; // Bludit answers 404 there
			}
		}
		foreach (array($site->uriFilters('admin'), $site->uriFilters('blog')) as $filter) {
			if ($filter && strpos(rtrim($path, '/') . '/', rtrim($filter, '/') . '/') === 0) {
				return null;
			}
		}
		$filter = $site->uriFilters('page');
		if (strpos($path, $filter) !== 0) {
			return null;
		}
		$key = rtrim((string) substr($path, strlen($filter)), '/'); // Bludit sends an address with a slash at the end on to the one without
		if ($key === '' || preg_match('/\.[a-z0-9]{2,5}$/i', $key)) {
			return null; // feeds, sitemap and the like are made by plugins
		}
		if (!$pages->exists($key)) {
			return $this->fromPlugin($key) ? null : 'a page that is not there';
		}
		$row = $pages->getPageDB($key);
		$not = array('draft' => 'a draft', 'autosave' => 'an autosave', 'scheduled' => 'a page that is not published yet');
		return isset($not[$row['type']]) ? $not[$row['type']] . ', "' . $this->plain($row['title']) . '"' : null;
	}

	// Plugins may answer at addresses of their own. If a plugin that is on names this one, it isn't ours to judge.
	private function fromPlugin($key)
	{
		global $pluginsInstalled;
		$first = explode('/', $key)[0];
		foreach ($pluginsInstalled as $plugin) {
			if ($plugin === $this) {
				continue;
			}
			$code = (string) @file_get_contents($plugin->phpPath() . 'plugin.php') . ' ' . json_encode($plugin->db);
			if (strpos($code, 'webhook') !== false && preg_match('#["\'/]' . preg_quote($first, '#') . '["\'/\\\\]#', $code)) {
				return true;
			}
		}
		return false;
	}

	private function settings()
	{
		global $site, $pages;
		$advanced = array(array('title' => 'Settings, Advanced', 'url' => HTML_PATH_ADMIN_ROOT . 'settings', 'note' => ''));
		$url = (string) $site->url();
		$host = strtolower((string) parse_url($url, PHP_URL_HOST));
		if ($url === '' || $this->isTestHost($host)) {
			$this->say('mend', 'Site address', ($url === '' ? 'empty' : $url) . '. Links, feeds and the sitemap are made from it', '', $advanced);
		} elseif (!$site->isHTTPS()) {
			$this->say('mend', 'Site address', $url . ', without https', '', $advanced);
		} else {
			$this->say('fine', 'Site address', $url);
		}

		$from = (string) $site->emailFrom();
		$at = strtolower((string) substr(strrchr($from, '@'), 1));
		if ($from === '' || $this->isTestHost(preg_replace('/:\d+$/', '', $at))) {
			$this->say('mend', 'Sender of mails', ($from === '' ? 'none' : $from) . ', so a mail for a new password is likely to be refused', '', $advanced);
		}

		foreach (array('homepage' => 'Home page', 'pageNotFound' => 'Page for wrong addresses') as $field => $name) {
			$key = $site->getField($field);
			if ($key) {
				if (!$pages->exists($key)) {
					$this->say('mend', $name, 'set to "' . $key . '", which is not there', '', $advanced);
				} elseif (in_array($pages->getPageDB($key)['type'], array('draft', 'autosave', 'scheduled'))) {
					$this->say('mend', $name, 'is not published', '', array($this->place(new Page($key))));
				}
			} elseif ($field === 'pageNotFound') {
				$this->say('look', $name, 'none of your own, so a wrong address ends on a bare one', '', $advanced);
			}
		}

		if (defined('DEBUG_MODE') && DEBUG_MODE && ini_get('display_errors')) {
			$this->say('mend', 'Debug mode', 'on, so an error shows visitors your code', '<code>DEBUG_MODE</code> in bl-kernel/boot/init.php');
		}

		$users = new Users();
		$where = array();
		foreach ($users->db as $name => $user) {
			if (isset($user['role']) && $user['role'] === 'admin' && empty($user['email']) && (!isset($user['password']) || $user['password'] !== '!')) {
				$where[] = array('title' => $name, 'url' => HTML_PATH_ADMIN_ROOT . 'edit-user/' . $name, 'note' => '');
			}
		}
		if ($where) {
			$this->say('look', 'Administrators without a mail address', 'who forgets his password can\'t get a new one by mail', '', $where);
		}
	}

	private function plugins()
	{
		$all = array(array('title' => 'Plugins', 'url' => HTML_PATH_ADMIN_ROOT . 'plugins', 'note' => ''));
		$closed = $this->plugin('pluginMaintenanceMode');
		if ($closed && $closed->getValue('enable')) {
			$this->say('mend', 'Maintenance mode', 'on, so visitors see its message and not your site', '', array(array('title' => 'Plugin Maintenance mode', 'url' => HTML_PATH_ADMIN_ROOT . 'configure-plugin/pluginMaintenanceMode', 'note' => '')));
		}
		$robots = $this->plugin('pluginRobots');
		if ($robots && preg_match('/^\s*user-agent:\s*\*\s*$(?:\R(?!\s*user-agent:).*)*?\R\s*disallow:\s*\/\s*$/im', $this->plain($robots->getValue('robotstxt')))) {
			$this->say('mend', 'robots.txt', 'tells every search engine to stay away', '', array(array('title' => 'Plugin Robots', 'url' => HTML_PATH_ADMIN_ROOT . 'configure-plugin/pluginRobots', 'note' => '')));
		}
		if (!$this->plugin('pluginSitemap')) {
			$this->say('look', 'Sitemap', 'the plugin that comes with Bludit is off, so search engines find new pages later', '', $all);
		}
	}

	// ----------------------------------------------------------------- helpers

	private function say($level, $check, $found, $mend = '', $where = array())
	{
		$this->found[] = compact('level', 'check', 'found', 'mend', 'where');
	}

	// The pages that anybody can open
	private function visible()
	{
		global $pages;
		if (!$this->keys) {
			foreach ($pages->db as $key => $row) {
				if (in_array($row['type'], array('published', 'static', 'sticky'))) {
					$this->keys[$key] = new Page($key);
				}
			}
		}
		return $this->keys;
	}

	private function place($page)
	{
		$title = trim($this->plain($page->title()));
		return array('title' => $title === '' ? $page->key() : $title, 'url' => HTML_PATH_ADMIN_ROOT . 'edit-content/' . $page->key(), 'note' => '');
	}

	private function plugin($class)
	{
		global $pluginsInstalled;
		return isset($pluginsInstalled[$class]) ? $pluginsInstalled[$class] : false;
	}

	// Is this the text that the installer wrote, in whichever language it ran?
	private function fromInstaller($word, $text)
	{
		static $words = null;
		if ($words === null) {
			$words = array();
			foreach ((array) glob(PATH_LANGUAGES . '*.json') as $file) {
				$list = json_decode((string) file_get_contents($file), true);
				foreach ((array) $list as $key => $value) {
					if (is_string($value) && preg_match('/^(example-page-\d-content|welcome-to-bludit|congratulations-you-have-|this-is-a-brief-description-)/', $key)) {
						$words[$key][$this->bare($value)] = true;
					}
				}
			}
		}
		$text = $this->bare($text);
		return $text !== '' && isset($words[$word][$text]);
	}

	private function bare($text)
	{
		return trim((string) preg_replace('/\s+/u', ' ', strip_tags($this->plain($text))));
	}

	private function plain($text)
	{
		return html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
	}

	private function short($text)
	{
		$text = $this->bare($text);
		return mb_strlen($text) > 60 ? mb_substr($text, 0, 57) . '...' : $text;
	}

	private function e($text)
	{
		return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
	}

	private function tidy($path)
	{
		$out = array();
		foreach (explode('/', $path) as $i => $part) {
			if ($part === '..') {
				if (count($out) > 1) {
					array_pop($out);
				}
			} elseif ($part !== '.') {
				$out[] = $part;
			}
		}
		return implode('/', $out);
	}

	private function isTestHost($host)
	{
		return (bool) preg_match('/^(localhost|127\.\d+\.\d+\.\d+|192\.168\.\d+\.\d+|10\.\d+\.\d+\.\d+|staging[.-].+\..+|.+\.(local|test|localhost|invalid|example)|example\.(com|org|net))$/i', $host);
	}
}
