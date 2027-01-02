# Changelog

All notable changes to this project are documented in this file. Versioning follows the scheme in `docs/roadmap.md`.

## [5.0.1] — 2027-01-02

Eight fixes, for the post list, updates and installing plugins. Plugin kit 2.1.0, which adds one interface for updater drivers; nothing changes for plugins and themes.

### Fixed

- **Installing a plugin** is no longer refused after you looked through the directory. Each button has a limit of its own (#2120), and a button that does reach its limit says to wait a minute (#2121).
- **The list of posts** goes by the date it shows, so editing a published post no longer moves it to the top (#2119).
- **An update no longer waits for a long queue.** The jobs in hand finish, and the rest carry on after it. A backup or an export under way is waited for, and the page says which (#2118).
- **Stopping an update in Stackstead** ends it. It used to start again by itself (#2117).
- **Pages with many ads** no longer keep the site busy with their browsers' security reports (#2127).
- **A list of choices** opens where its box starts, and no longer sticks out to the left of it (#2111).
- **A package behind passkeys**, which Teme doesn't offer yet, is on its newest version, with the fix published for it (#1057).

### Database

- `contents` gains two indexes, `contents_list_shown` and `contents_list_author_shown`, and the months of the Date filter are counted again. This takes a moment on a large site. No content changes.

## [5.0.0] — 2027-01-01

AI assistants and other apps can work on your site, as far as you let them. Home starts with what needs you. Pictures can be cropped, turned and flipped. The site's email is set up in Settings, pages are put in order in their tree, and more than 120 faults are fixed. Plugin kit 2.0.0; plugins and themes made for kit 1 keep working.

**What you may notice at once**

- Home has a new layout. A Home that someone arranged stays as it is.
- Pictures in articles show the credit they have in Media, where they had none of their own.
- Your home page is shared under its full title, where it had the site's name alone.
- A site that can't send email says so, with a button to set it up.

### Added

**Apps and AI assistants**

- **Settings › Apps and AI assistants**, in place of API tokens: connect any app that supports MCP, the open standard for connecting AI apps, by signing in or with a token. You choose what each one may do, from only reading to everything here, see what it did, and undo most of it. It is off until you switch it on. A token you have keeps exactly what it could do (#1880).
- **An app can do a writer's whole job**, as far as you allowed it: find, write, change, publish, schedule and trash posts and pages, add pictures, and look after categories and tags (#1878). It can also set an item's language, what it translates and its authors (#592).
- **Pictures in an article an app sends** are copied into Media when they are on another site (#587).

**Home**

- **A new Home** for each person, by what they may do: what needs them, how their posts do, the latest posts and their recent work, with publishing, coming up, new comments, site health and a quick draft at the side (#1900).

**Pictures and media**

- **Edit image** crops, turns and flips a picture. Every place that shows it follows when you save, and the original is kept (#79, #2079).
- **SVG pictures** can be added to Media and used as the logo. Each one is written afresh with only its drawing, so nothing in it can run (#926).
- **A picture's credit** in Media shows in articles that give none of their own. **Show no credit here** leaves it out of one article (#2013).
- **A new picture's title and alt text** can start from its file name, when the name says something. Off at first (#590).
- **A picture from a plugin's library** can be given its file name, title, alt text and caption before you use it (#1938).

**Pages, menus and regions**

- **The Pages tree** puts pages in order and under one another, by dragging, with the keyboard or from each row's menu, with Undo. **Under** in the editor and in Quick edit does the same for one page. Old addresses lead to the new ones (#57).
- **Featured posts** can leave out posts already shown on the page (#1413, #1910), and be in the order you choose: newest, oldest, A to Z or Z to A (#2003).
- **A menu item can have an icon**, where the theme shows them (#1412).
- **A card in a region** can be hidden and shown again with everything in it (#1905).

**People and languages**

- **Edit profile** in People changes what readers see of someone else: their picture, name, biography, title, what they cover and links. **Writers with no account** can have a picture and profile too (#1903).
- **The writer's picture beside their name**, two switches in the default theme, off at first (#1944).
- **A theme's words** can be written in each of the site's languages (#1940).
- **The language switcher** stays on search, not-found and writers' pages (#1941).

**Settings and tools**

- **Settings › Email**: choose your email service, fill in what it gave you, and send a test. The connection is always encrypted, and the password is never shown again (#646, #174).
- **The home page's own title, description and picture** for search engines and shared links, in Settings › Search and social (#2014).
- **Tools › Page cache** shows how many pages are saved, clears one address, and prepares pages before readers ask (#205). **AI activity** can be downloaded as a spreadsheet (#206).

**For plugins**

- Find files in the library (#1411); read terms (#1773), what a link by ID leads to (#1771), what the site answers at an address (#1912), the theme's regions (#1865), and whether the plugin's websites and scripts are allowed (#1866).
- Hear when a live item's address changes, and when Quick edit changes a live item (#1765). `TermUpdated` has the slug the term had (#1776). A draft says which revision is scheduled (#1417), a published body has its terms and credits (#1766), and a queue lists published items (#1419).
- Put fields on the Search tab (#1933) and in Quick edit (#1841). Show a panel or a column on every content type, or on those chosen in the plugin's settings (#1768). Make stages while the plugin runs (#2041).
- Count visitors as well as views: each counted view carries a code for its reader that changes every day and says nothing of who they are (#1056). A plugin that deleted its counts can have Teme drop the numbers it kept (#1902).
- New in the component kit: a list people put in order (#1909) and a preview in the site's theme (#1908). A plugin's own picture shows in the menu and at the head of its page (#1193).

**Developer kit 2** (#820)

A plugin or theme that names kit 1 in `requires` keeps running on Teme 5, as kit 1 promised, and stops at Teme 6. One that names `^2.0` meets five changes, and most need only the new number. The guide "Move a plugin to developer kit 2" has the details.

- `ContentWriter` adds a category or tag the site doesn't have only for a plugin granted `terms.write`. For any other, the write is refused.
- A `<script src>` in a plugin's markup stays only when the plugin declared the script, or when it comes from a website allowed for the plugin.
- `SearchHit` carries plain text and where the matches are, in place of HTML. This one changes for kit 1 too: Teme's own search answers in place of a search engine that builds the old form.
- When a listener on any gate fails, it is recorded and passed over, and what it was asked about goes ahead.
- The contracts Teme implements may gain a method in any minor version. `Teme\Testing\StandIn` stands in for them in a plugin's tests.

### Changed

- **Bulk edit** is shorter. It says what will change before you press, takes scheduled items off the schedule when you choose Draft, says briefly what happened, and has Undo (#2046, #2044, #2045).
- **Tools › Updates** is shorter. It says what is new in plain words with pictures (#1918), no longer says that updates can't run when only a check failed (#1919), leaves the technical details to the guide (#1920), and says how long your own last update took (#2006).
- **Tools › Jobs** lists each schedule once, and Mine holds only what you started (#2009).
- **A plugin update that asks for more access** needs one yes, not two (#2040).
- **A plugin's page** has **In your menu**, which moves it or takes it out (#1934).
- **Long text in lists** wraps, and the buttons stay in view (#2008, #2010). On a phone every list is cards.
- **Messages after a save** name what was saved, such as "Ad saved.", and nothing more, unless there is something left for you to do (#2107).
- **The packages Teme is built on** are up to date, with the security fixes published for them (#2032).

### Fixed

**Writing, media and lists**

- The Alt text box in the Image panel can be seen (#2030). On a phone, a picture's buttons no longer overlap (#2031), the Media window has more room (#2035), and the drag handle stands clear of a card's name (#2073).
- Files kept in a bucket or behind a CDN show in the admin (#1492).
- Moderating a comment keeps you on the page you were on (#1491). Changing how many rows a list shows says that it is loading (#2043). Language and plugin filters count among the filters (#1636), and the page box works on an iPhone (#1683).
- "Used in" on a file shows more than 20 places (#1649), and Load more in Media says when it fails (#1639).
- A replaced picture's color is read again (#1608), a long caption is no longer cut short (#1609), and adding files by command goes on past a missing one (#1629).
- Compare versions shows names in place of long IDs (#1550). The address preview has the parent category (#1555), and its help names the right kind of item (#1676).
- Hidden pinned tools take no room in the editor (#1677), F5 works in a time field (#1708), and "Yesterday" is right around a clock change (#1741). A plugin's panel is no longer cut off at the side (#2011).

**Settings, menus and regions**

- New two-factor recovery codes can be made (#1524).
- A card added to a region with no change stays (#1539), and one dropped outside its list is let go (#1704).
- The menu editor says when an item is private or in a hidden language (#1622).
- The posts page can be taken away again (#1680). Types and taxonomies no longer say "unsaved changes" after a save (#1717), and a type about to be public shows its address (#1739). A taxonomy's form and list say what belongs to a plugin (#1510, #1615).
- Saving something unchanged is no change (#1618, #1640), plugins are listed once in Settings (#1625), and Back keeps the colors you chose (#1740).
- A read notification shows as read at once (#1536), and the status sheet closes when you open a page from it (#1537). Tools shows every page cache warning (#1623), and a warning about redirects leads to the right page (#1624).
- A token can be given to anyone, however many people there are (#1620).
- A screen reader hears the right words for languages, paused backups and refused choices (#1645, #1653, #1707).

**Imports**

- An import no longer switches **Discourage search engines** off, so a site being prepared stays out of search until you say so (#2100).
- Very large export files no longer run out of memory (#1473), and files that were never imported are deleted (#1476).
- An import of chosen categories brings no pictures of the posts left out (#1477), and keeps a post's own social image when pictures come later (#1478).
- The suggested category address counts links with `www` and without (#1558). An import keeps its own redirects up to date (#1559), tidies its list of misplaced pages (#1560), says the right reason when it can't change addresses (#1561), brings a changed number (#1548), shows each step (#1566), and names a site connected live as that (#1570).
- A plugin's importer is never given a deleted person (#1565). The command that converts old blocks takes administrators only (#1631).

**Languages, redirects and the fediverse**

- A theme's chosen category leads to the page's own language (#1516), and marking a translation as up to date counts it at once (#1545).
- A redirect that can't work yet is shown as waiting (#1553, #1554), and the nginx export keeps the order Teme uses (#1552).
- Followers hear when a post is changed or removed (#1508), also after its author changes (#1509). Someone who leaves while an account is off is no longer counted (#1612). Replies brought from WordPress can be edited and deleted (#1506), and the fediverse can be turned on after an import (#1507).
- Records of what was sent are deleted after 90 days (#1610).

**Plugins and themes**

- A script that waits for a visitor's consent waits also when a plugin places it inside an article. It ran at once there (#2097). A script or stylesheet declared for an insertion is linked when the insertion is inside an article too (#2098).
- A saved source can be removed (#1486), and uploads that were never installed are deleted after a day (#1581).
- The question before a plugin is turned on says only what it asks for (#1538), and messages name the right place (#1699). Later stays in the directory (#2048), and a slow answer no longer swaps the plugin you are looking at (#1638).
- Plugin tables name what they will delete (#1702), and never leave you on an empty page (#1701). An export of a plugin's records can always be imported again (#1600).
- A plugin's failures are recorded against it (#1723), two routes can't have one ID (#1724), and a handler that times out ends (#1613). A plugin can ask for the size of a large file (#1494), and hears of every author's feed (#1607). A search plugin's counts reach the search page (#1729). Menus keep their networks when a plugin listens for them (#2025).
- A design with a deleted menu can't be published (#1621), and the brand color is checked against the chosen style (#1517). The theme check and the new theme command agree on what they accept (#1626, #1627, #1628, #1633).
- The guides say what a failing check does (#1722), describe every hook (#1632), and use the page's own number format (#1970). A plugin's `.git` folder no longer slows a development site (#1921).

**AI and views**

- An answer that was paid for but couldn't be used counts toward the budget (#1710). Suggested alt text keeps its quotation marks (#1728), and proposals survive a lost connection (#1646, #1647).
- Articles missed by search by meaning are found again (#1711), a stopped catch-up says so (#1725), and removing an earlier model's data removes all of it (#1727). The most used task has its name (#1726).
- View counts no longer stop when many posts have none (#1514), and every post gets its 30 days (#1515).
- Connected accounts say why saving or connecting failed (#1641, #1642).

**Running a site**

- `off` and `no` turn a server setting off (#1719).
- A visitor refused because of a wrong `APP_URL` is written to the log and told in Tools (#1747, #1748). Warnings about hidden visitors come back at once (#1579, #2066).
- One failed email no longer keeps news of a release from everyone else (#1578). An update whose site doesn't answer is switched back after 15 minutes (#1577), and only this site's exports are counted (#1574).
- Two databases with similar names no longer share a login (#1575), and a database password may hold quotes (#1720).
- A backup shows 100% only at its end (#1569), its place's folder and region can be cleared (#1733), and checking a recovery key says when the connection drops (#1651).
- Clearing a page by an address that can't be read says so (#1734), and preparing pages reaches the articles on sites with many categories (#2071). An author with no posts has a total (#1604).

### Theme view data

- `$navigation`: each item gains `inside`, for the section the reader is in (#1945), `icon` (#1412) and `term`, whose `count()` is the number of stories (#1949). Existing keys are unchanged.
- **Writers:** a person has `role`, `coverage`, `links` (#1904) and `initials`, a link has `network` and `icon()` (#1951), and a writer's page has `picture` (#1942). `<x-teme::people>` joins several names as the language does (#1968), and `<x-teme::faces>` draws their pictures (#1944).
- **Categories:** `siblings` (#1414) and `topics` (#1984) on `$page->subject`, `id` (#1888) and `ancestors()` (#1955) on a term.
- **Stories:** `updated` and `updatedText` on a listing item (#1870), `fullUrl` (#1988) and `parts` (#1943) on an article, `width` and `height` on every picture (#1950), and up to 12 related posts (#1947).
- **The site:** `publisher` and `publisherOwner` (#1946), `regionCards()` and `regionHasContent()` (#1952).
- **New:** `unique` in `<x-teme::items>` (#1910), `<x-teme::icon>`, `<x-teme::network-icon>` (#1986) and `@number(...)` (#1970).
- **The default theme** joins three or more writers as the page's language does: in American English, "Ada, Mara, and Tunde".

### Database

- New tables: `oauth_clients`, `oauth_auth_codes`, `oauth_access_tokens`, `oauth_refresh_tokens`, `app_signing_keys` and `api_changes` for apps and AI assistants; `teme_release_words`, what a release says is new; `plugin_stages`, stages a plugin made; `figures_asked`, which posts' views were asked for.
- New columns, empty for what is there now: on `navigation_items` an icon, on `bulk_run_items` what an item was, on `people` a picture and a profile, and on `media` how a picture was edited. `tracked_jobs` says why a job began, `api_keys` is ready for apps that sign in, and `figures_sources` says when its figures were last cleared.
- A new permission for Settings › Email, given to administrators.

## [4.12.5] — 2026-12-29

### Fixed

- **A category's page** lists its subcategories' articles too, newest first, each once. So do its feed, its count and a Featured posts card for that category. They showed only what was filed directly under it (#1891).
- **On a page in another language**, the default theme's links home and its search stay in that language. They led to the site's main language, where a search found nothing in the reader's own (#1991).
- **A writer's name on an article** in another language leads to what they wrote in that language (#1992).
- **Installing from GitHub** no longer fails after two or three plugins or themes in an hour. Teme reads the versions it needs without using GitHub's hourly limit. If GitHub does refuse, it says so and when to try again (#1835).
- **Large sitemaps** number their later files, such as `sitemap-items-post-2.xml`, where a long ID stood. The old addresses lead to the new ones (#1928).
- **For theme developers:** `teme:theme:check` reads only what a theme ships, never a draft kept beside it, and names the file it found each sign in (#1982). It also names ids that a heading in an article could take too (#1996). The starter theme and `<x-teme::search-overlay>` use the page's language for the way home and the search (#1991).

### Theme view data

- `<x-teme::search-overlay> action`: may be left out or `null`, which now means the home page of the page's language in place of `/`. A theme that passes its own address changes nothing (#1991).

## [4.12.4] — 2026-12-29

### Fixed

- **An article made private** leaves a search plugin's index at once, where its full text stayed. One restored from the trash, or made public again, is back in site search (#1712).
- **A plugin's script approved before** waits for a reader's consent once the plugin asks for that. It went on running for everyone (#1501).
- **A plugin that brings its own content type** can be turned on when its editor fields, checks or panels are for that type (#1498).
- **A plugin update that only raises its download limit** can be approved on Plugins. The button offered database changes, which always failed (#1496).
- **Another version…** starts nothing when the version asked for is the one installed, and says so (#1837).
- **A plugin's button that fails halfway** leaves nothing behind, so pressing it again can't do its work twice (#1497).
- **Pictures from a photo server of your own**, entered in a plugin's settings, can be chosen as well as seen (#1505).
- **A category or tag just picked** in a plugin's form shows its name at once, in place of "Not found" or a long ID (#1540).
- **Import settings:** **Cancel** lets the chosen file go. It stayed ready to apply (#1700).
- **Two icons a plugin may use in the menu**, layout and grid, are drawn. They came out as a circle (#1867).
- **Plugins that read many published articles** at once are quicker on large sites (#1551).
- **A plugin is told** when a value in its card changes from 0012 to 12 (#1730).
- **On a site without a separate queue**, a plugin's job can ask twice in a minute for the site's pages to be drawn again. The second time failed (#1864).

## [4.12.3] — 2026-12-29

### Fixed

- **After an install, an update or a removal** of a plugin or theme, readers get the new pages at once. The installer couldn't empty the page cache, so old pages stayed until their time was up (#1444).
- **A plugin's work after a scheduled publish** runs as the administrator who agreed to the plugin, as the handbook says. It ran as nobody, so a plugin that sends posts elsewhere could refuse them (#1916).
- **Turning on or choosing an image service** redraws every page, so none keeps the old picture addresses (#1598).
- **Installed themes' styles and scripts** are kept by browsers for a year, as Teme's own are. They were asked for again on every visit (#1721).
- **Previous and next page links** change when a page is added between two others (#1603).
- **A cached page file that can't be deleted** is tried again every few minutes. It was forgotten after one try and served for good (#1606).
- **The home page in another language** gives search engines its own address, not the main home page's (#1499), and **the posts page in another language** uses its own search title and description (#1500).
- **A theme just installed** is on Themes right away, and Teme says that it is installed. The page could open as it was before the install. Plugins had the same fault (#1931).
- **Themes** puts a dot between a theme's author and its website, and calls the link **Theme's website** (#1932).
- **Teme Default:** with **Show author and date on cards** off, the first and the pinned posts hide them too when the front page has no header (#1737).
- **Load more** adds the next posts once, however often it is clicked (#1742), and tells screen readers how many came on the last page too (#1743).
- **Search suggestions** close when you leave the search field and don't come back (#1744).
- **The search on Tools › Redirects** keeps every space and letter you type (#1716).
- **Number boxes:** 1.05 can be typed in a plugin's tab in Search and social and in a plugin's own forms, such as an ad's, where it became 15. A theme's settings show it as typed too, though they take whole numbers (#1924).
- **Checks** no longer asks for an excerpt when the meta description is written, and long lines in **Publish this post?** wrap under their own words (#1929).
- **Create a token:** the password question's buttons no longer stand on a white block, and the list of abilities says "token" everywhere (#1927).
- **Media sources** have 8 seconds to answer a search, up from 3, so slower ones such as Openverse work (#1937).
- **A plugin's card setting** with a backslash in it comes out as typed (#1731).

## [4.12.2] — 2026-12-28

### Fixed

- **Copy my text**, offered when someone else changed the article you are writing, keeps line breaks, list items and table cells apart (#1669).
- **Using several plugin suggestions at once** puts each link on its own words, also when you type while a new tag is being made (#1675).
- **Ctrl S** saves with Caps Lock on (#1634).
- **Number boxes:** 1.05 can be typed in a plugin's panel, where it became 15 (#1672). A number set by a plugin's suggestion, or put back by **Undo**, shows in its box (#1671). Turning the mouse wheel scrolls the page and no longer changes the number (#1885).
- **The editor** no longer says it is offline when the text is saved and only the version after it wasn't (#1668).
- **A link whose title couldn't be loaded** is no longer called missing for the rest of the visit. Teme asks again the next time you open it (#1666).
- **A picture, video or audio file whose details couldn't be loaded** is no longer called gone from the library. **Try again** loads it (#1667).
- **The search in the link box and in Featured posts** shows results for the words you typed last, also on a slow connection (#1665).
- **Checks** warns of links inside FAQ answers and Steps that lead to something readers can't open (#1674).
- **Choosing Quote** for a heading inside a quote keeps the quote (#1664).
- **Fix beside Structured data** opens the **Schema** tab. It did nothing (#1673).
- **Two cards of the same plugin** open at once each keep to their own fields: a label no longer switches the other card's field (#1670).
- **A plugin's action buttons** show on its settings page when the plugin has no other page for them (#1901).

## [4.12.1] — 2026-12-28

### Fixed

- **Tools › Updates** no longer promises a backup when backups aren't set up. It says that none is taken, with a link to set them up (#1917).
- **ads.txt** keeps what you typed while you look at the other choice (#1643).
- **Settings › Languages** keeps ticks you haven't saved under **Translated content** when you add, move or remove a language (#1644).
- **Converting imported blocks** changes a published article wholly or not at all. When publishing failed, a hidden draft was left behind (#1596).
- **A fediverse edit that gives only a reply's address** no longer deletes the comment (#1611).
- **Two records in a plugin whose IDs are nearly the same** can't take each other's secret. The second is refused, with the reason (#1592).
- **An import** can't put a category inside its own child when someone moves one meanwhile (#1617).
- **Two people saving items with the same terms** at the same moment no longer block each other (#1616).
- **A type or taxonomy deleted and made again** starts at the address you give it, not at its old one (#1614).
- **The message after a save** shows every time. When Teme was looking something up in the background, as it does while you type a redirect's address, "Redirect added" was often lost (#1923).
- **The daily trash clean-up** goes on when a file is restored while it runs (#1732).

## [4.12.0] — 2026-12-28

Featured posts can show a random mix, and nine faults in menus, regions and the plugin panel are fixed.

### Added

- **Random**, a third choice in **Featured posts**, beside **Latest** and **Chosen**: a mix of old and new posts that changes every day, from the whole site or from one category or tag (#1897).

### Changed

- **A plugin's or theme's panel**, before you install it, has a link to its page in the directory, **See pictures and details**, in place of the pictures, which lay over the words (#1898).

### Fixed

- **Navigation › Add an item** lists pages as well as posts. The newest ten items filled the list, so a busy blog showed no page until you searched (#1886).
- **The rows of a menu line up**: every name box has the same width, and a long web address is cut short, with the whole of it in **Details** (#1887).
- **Editing a card in a region:** the window's title and buttons stay above what scrolls under them (#1892); the choice of posts shows once, not twice (#1893); its settings are in the admin's own type (#1894); and selected words in a box no longer vanish when you click elsewhere (#1895). A screen reader now names what is being edited (#1911).
- **A click outside a card's window** no longer throws your changes away. Once you change something the window stays open, and closing it asks first (#1896).
- **What a plugin may do** is told in plain words for every permission. A few showed a code name, such as `import.wordpress` (#1899).

## [4.11.0] — 2026-12-27

Teme asks for your password less, your own ad code works as soon as you save it, and a plugin's page can have its own buttons.

### Added

- **Add**, such as **Add ad**, stands on a saved item's own page in a plugin, beside **All ads**, so the next one needs no way back to the list (#1884).
- **For plugin developers:** a kind of record names up to two of the plugin's actions as `actions`, and its page shows them as buttons, with the same dialog and checks as in the table. An `any-screen` part can stand on one item's page, with `*` in its address, such as `media/*`.

### Changed

- **Your password is asked for less.** Signing in with it counts, and it lasts eight hours, not 15 minutes. Refusing or taking back what a plugin may run, and calling off an install, no longer ask. People and their roles, API tokens, backup places and recovery keys, a copy of the whole site and your email address still ask after 15 minutes. **Settings › People** says how long it lasts; a site that chose its own time keeps it (#1813).
- **Saving your own ad code approves it.** When a person who may change the site's code saves an ad, its scripts and the websites it names work at once. What someone else saved still waits for you (#1877).
- **One Approve and one Refuse** decide on everything an ad's code waits for. The box of websites under each ad is now one line, which opens when you need it (#1875).
- **What a plugin may run and load** is listed in its own **What it may do**, on **Plugins**. **Settings › Site code** holds only the site's own code again (#1879).

## [4.10.1] — 2026-12-27

### Fixed

- **Updating or installing a plugin or theme** works when the directory has changed in the last hour. It failed at "Prepare a new copy" with "doesn't match its signed list", until Teme next read the list. Teme now asks for the new list and tries again, and **Check for updates now** reads it too (#1881).

## [4.10.0] — 2026-12-27

A WordPress import that keeps every picture, one rule for old attachment pages, and posts found by their address.

### Added

- **An import can be changed and run again.** A finished import's report has **Change what comes across**: the plan opens with the last choices, to tick something left behind or to retry what failed. Nothing comes twice, and what you changed here stays (#1853, #214).
- **A post or page is found by its address**, as well as its title, in **Add a redirect**, in links and in menus. Paste it with or without the site's name; an old address finds it too. An address typed for a redirect that belongs to a post here offers to lead to the post itself (#1862).
- **Don't keep them**, a third answer for an import's old attachment pages: each one answers "not found" (#1860).

### Changed

- **Old attachment pages take one line, not a redirect for each picture.** An import of 10,000 pictures wrote 10,000 redirects, and the ones you made were lost among them. One rule now answers for all of them, with one line and one switch on **Tools › Redirects**. The update takes in the rows an earlier import wrote, and leaves any you changed; a redirect of your own comes first (#1860).
- **Pictures from other sites stay pictures.** An import turned each into a link, unless its site was ticked to be copied. They now go on showing from where they are, as they did on WordPress. The editor names the site, and the report counts them (#1839).
- **New versions of plugins and themes** are looked for every hour, not once a day (#1858).
- **Update now** says that the new version starts within a minute, with **Cancel**, until the update begins. It said "Updating" at once, beside a button that could still stop it (#1846).
- **Add code to every page** stands above the list on **Settings › Site code** (#1854).

### Fixed

- **An import that brings the pictures after the articles** keeps its galleries. A post with a gallery block failed as a whole (#1455), a `[gallery]` was left out (#1470), and pictures inside a page builder's blocks became text or links (#1469).
- Child pages brought by a second import go under their parents when the first brought no pages (#1479).
- A second import leaves a category where you moved it, and says so. It moved it back, and its address with it (#1480).
- Opening a plugin whose new version waits for more access leads to **Plugins** and says why. It answered with an error page (#1859).
- **Setting up two-factor sign-in** shows the recovery codes. The page closed before they could be read (#1715).
- **Tools › Redirects** keeps **Hits** and **State** in view beside a long address (#1861).
- **Plugins** and an import's report no longer read every article each time they open, nor every three seconds while blocks are converted (#1495).

### Security

- Carbon, the library that reads dates, is updated for two notices: a very long date could take a lot of the server's time (#1851).

## [4.9.13] — 2026-12-27

Bug fixes: plugins' settings that wouldn't save, and their pictures in Add plugin.

### Fixed

- **A plugin's settings with several content types to choose** save again. Whatever was ticked, the page answered "Choose a content type this site shows to readers here." and saved nothing, the plugin's keys included (#1847).
- **A plugin's screenshots** show at their full height in Add plugin and Add theme. They were squeezed into a thin strip when the panel held more than the window (#1849).

## [4.9.12] — 2026-12-27

Bug fixes: posts sent by a program, and what Add plugin says.

### Fixed

- A post sent with an API token keeps the spaces beside bold words and links. They ran together (#1844).
- Reading a plugin **From GitHub**, or from a ZIP, names what it uses AI for and what it reads from a WordPress import. Both sentences ended early (#1842).
- **Add plugin** and **Add theme** say that everything was checked by Teme's directory only where the directory is shown, not beside **Upload a ZIP** and **From GitHub** (#1843).

## [4.9.11] — 2026-12-26

Bug fixes: quicker installs, and pages that say what happened.

### Added

- Four pages in the developers' guide: the component kit, the read API, and where to start with a plugin or a theme (#1829).

### Fixed

- **Installing a plugin or theme** starts within a second or two and goes from step to step without a pause. The installer could rest for half a minute before it began, and for three seconds after each step (#1832).
- When the backup an update makes first fails, **Tools › Updates** says why, where it only said that it had (#1831).
- Moving a post or page to the trash from its editor leads to its list. It ended on a page that said nothing was there (#1833).
- A long address in a list's column wraps inside it, with the whole of it on hover, where it ran under the row's menu (#1834).

## [4.9.10] — 2026-12-26

Bug fix: the sitemap.

### Fixed

- The sitemap answers again on sites where a content type or taxonomy has an underscore in its key (#1827).

## [4.9.9] — 2026-12-26

Bug fixes: plugins, connected accounts and people's pictures.

### Fixed

- **Connected accounts:** a service that is down, slow or asked too often no longer marks an account as needing sign-in (#1489, #1583). An account whose service forgot Teme's app can be connected again (#1584). An account disconnected on purpose no longer counts under Needs attention (#1587).
- **Installing and updating:** an install stopped just after it went live is no longer recorded as failed (#1580). A version that couldn't be installed once is tried again at the next look (#1487). Undo is offered only when there is an earlier set to go back to (#1582). Choosing another package no longer keeps the last one's version (#1678), the same ZIP can be chosen again (#1681), and a package from the directory says so in words (#1679).
- **Plugins:** jobs set to run every minute no longer skip one (#1594), and a job's error is logged once a try (#1595). A record that can't be read says so rather than "not found" (#1590), and a row shows as queued only for its own plugin (#1591). A plugin that uses PHP 8.4's `private(set)` is accepted (#1588). The uninstall screen leads to an item that can be opened, or to the trash (#1601). The Plugins page no longer blames the server's console for a plugin turned off by someone whose account is gone (#1599).
- **Converting imported blocks:** a run stopped by turning its plugin off can be carried on (#1593), and its message counts blocks as blocks (#1597).
- **People:** a new or removed profile picture shows at once on cached pages (#1490). A picture stays while Gravatar is in trouble (#1586). The export of a person's data holds their public role, coverage and links (#1585).

## [4.9.8] — 2026-12-26

Bug fixes: media, menus and the lists.

### Fixed

- **Pictures:** a full disk or a store that doesn't answer no longer marks good pictures as unreadable; their sizes are made once it works again (#1503).
- **Moving media to a bucket:** a catch-up starts only after a copy in which no file failed, so none is left behind (#1504).
- **A file's details** say when they couldn't be loaded, with Try again, in the library and the picker (#1648, #1687). Replace shows how far it is, and says when the connection dropped (#1650). The alt text keeps the cursor and what is being typed while a save finishes (#1688). Edit image shows why a save was refused (#1637).
- **The media picker** offers and chooses only the kinds of file it was opened for (#1686). It says when an image couldn't be prepared rather than waiting for it (#1696), and when a search failed, and drops the answers to earlier searches (#1698). The keyboard reaches the files a search found (#1694). A refused picture's message goes when another is chosen (#1695).
- **Uploads:** pressing Upload anyway or Retry twice sends the file once (#1697).
- **Menus:** a web address without a label is named in full (#1690).
- **Lists:** Undo on a removed view keeps a view saved since (#1691).
- **The command palette:** Enter on Close closes it (#1692), and it no longer says that nothing matches while it is still searching (#1693).
- **Settings:** the marked section tab follows when you scroll back up (#1689).

## [4.9.7] — 2026-12-26

Bug fixes: the editor.

### Fixed

- **Writing:** Turn into changes a whole list or quote, not only its first line (#1526). Ctrl+B makes text bold without moving the admin menu (#1543). A pasted link whose title holds ">" stays a link (#1657).
- **Links:** "Open in a new tab" can be changed on a link to the site's own content (#1654). The link bubble shows on the next link after Esc (#1656). The Address field keeps the letters of a pasted address in any script, and reads "Review: iPhone 15" as words (#1529).
- **Returning an item to its writer:** the note stays until it is sent, also while a block's settings are open (#1527).
- **Blocks:** how many featured posts to show can be retyped (#1660). An imported block's nested settings are readable (#1661). Clicking in a plugin block's settings no longer counts as a change (#1662). A picture that fails to upload after its place was moved says why and can be tried again (#1658).
- The recent items in the editor's top bar are of the type being edited, however many others changed since (#1655). A screen reader hears a draft's status and stage (#1663).
- **Home:** figures from an earlier day show their day, not only a time (#1659).

## [4.9.6] — 2026-12-26

Bug fixes: backups, moving a site, and addresses.

### Fixed

- **Restoring:** the last check asks only for a page readers can open, so a newest item from a plugin that isn't back yet no longer leaves the site closed (#1456). Media that is already there no longer counts as missing when Teme works out the room it needs (#1484).
- **Moving a site:** a move that stopped half-way keeps the site closed until it is finished, however long that takes (#1482, #1572), and the browser that started it can try again for as long as that lasts (#1483). A restore from the terminal that finishes it opens the site. The log says why a move stopped (#1571). Looking through a distant place with many backups no longer times out (#1485).
- **Backup places:** two people removing the last two at the same moment leave one (#1573). A test restore that was killed no longer leaves the database's copy on the disk (#1576).
- **Addresses:** a private item, or one in another language, no longer counts as a clash (#1466). A second change of the addresses made while the first is still being carried out is carried out too (#1467).
- **Redirects:** the nginx export leaves out redirects that wait for a page or an old address, and marks rules that could cover live pages (#1468).

## [4.9.5] — 2026-12-26

Bug fixes: bringing a site in from WordPress or another system.

### Fixed

- **Export files:** an upload that loses its connection at the start or the end tries again, and says so when it can't go on (#1682). A refusal at the end is shown, never taken for success (#1718). A file Teme stopped reading says so instead of loading for ever (#1472, #1534). The size limit is shown as it is, so 1.5 GB no longer reads as 1 GB (#1562). A post whose text shows a DOCTYPE no longer gets the whole file refused (#1556).
- **Starting an import:** the choices made on the form stay when Teme asks for the password (#1462).
- **While an import runs:** its export file can't be deleted (#1474). An import that stopped is marked as stopped on its timeline (#1685). The other addresses of the old site stay with the right import (#1684).
- **Pictures:** Teme says so when the export file it needs is gone, rather than starting a run that brings nothing (#1475). The report counts only the pictures that import brought (#1563).
- **A copy of the uploads folder** is found inside a folder with a name such as old-uploads (#1567), and a folder Teme can't read is passed over (#1568).
- Buttons that call, email or go to a place on the page keep their link (#1471). A paragraph that was never closed no longer swallows those after it (#1557).
- Menu items that lead to a category do so when a plugin reads the old site's file (#1481).
- Rank Math's first sitemap address is redirected too (#1564).

## [4.9.4] — 2026-12-26

Bug fixes: menus, addresses, comments and the editor.

### Fixed

- **Menus:** Save works again after a lost connection or a server error (#1521). Email and phone links stay when a plugin changes a menu (#1518). Deleting a menu chosen for another language shows the default language's menu there, never nothing (#1519).
- **Editor:** Save, Publish and Ask AI say so when the connection is lost (#1528). Adding a tag keeps the cursor in the field, so the next one can be typed at once (#1533). A card's side panel no longer shows another card's lists (#1530).
- A password asked for again no longer drops what it was asked for: switching site code off, deleting it, and revoking an API token (#1523).
- A title is no longer refused because another address ends in a long number (#1511), and a restored post keeps a number that belongs to its title, as in covid-19 (#1544). An empty address is refused (#1547).
- **Quick edit** saves a comment that came without an email address (#1512).
- Media files brought in with Load more show their changes (#1522).
- A plugin's chosen category or tag stays chosen on sites with more than 500 of them (#1513).
- An open editor no longer puts back a number an import has changed (#1549).
- The search page's heading is in the page's language (#1605).
- An API token works through the day it expires on, by the site's clock (#1619).
- Turning a plugin off from the server says which plugin still needs it (#1630), and a failed export of a plugin's records names them properly (#1602).

## [4.9.3] — 2026-12-26

Bug fixes: saves, undo and copies that lost something.

### Fixed

- **Theme settings:** a change made just before Save is saved with the rest (#1541), and so is one whose draft couldn't be saved at first (#1542). The preview is no longer left covered after a failed save (#1705), and Discard says so only when it worked (#1706).
- **Menus:** a change made while the menu is saving stays, still to be saved (#1635).
- **Regions:** Undo on a removed card brings back that card and leaves everything done since (#1703).
- **Quick edit:** choosing another picture clears the old picture's alt text (#1520).
- Pasting text where only the space between two words was bold, italic or a link keeps the space (#1525).
- Undo beside a plugin's suggestions takes back those suggestions, not what was written after them (#1531).
- **Link a different post** changes the translation in one step, so a refused link never loses the one there was. Posts that can't be linked aren't offered (#1532).
- Undo after moving many posts to the trash brings them all back, even when the work was interrupted (#1546).
- A scheduler that was stopped suddenly no longer holds back scheduled posts for up to a day (#1493).
- Regenerating image copies during a backup keeps the new share images and site icons (#1502).
- On a copy of a site, a new password is no longer refused as leaked (#1488).
- Attaching an uploads copy opens the picture choices on the import plan at once (#1535).

## [4.9.2] — 2026-12-26

Bug fixes: words, settings and keys that could be lost.

### Fixed

- Typing in an old tab no longer deletes the newer unsaved words from another tab (#1464).
- **Quick edit** shows and saves the publish date in the site's time zone. It used UTC, so a post could vanish until the hour came round (#1465).
- Emptying a number in Settings returns it to its default. It was saved as 0, which could sign everyone out or break pages with comments (#1459).
- Discarding a region's changes also cancels them if they were scheduled. They went live anyway (#1460).
- Changing the language of a scheduled post, or one in review, publishes it under the new language's categories (#1463).
- A key made for a plugin's record is made once. Saving the form again replaced the one just copied (#1461).
- A plugin's stored keys are no longer deleted by a save that changes nothing (#1458).
- Importing a plugin's records keeps the fields the file leaves out (#1457).
- One plugin with a mistake in its manifest no longer stops every other plugin (#1589), and one with a broken address pattern is refused, naming the address, before it can take pages down (#1709).

## [4.9.1] — 2026-12-26

For plugin developers. Nothing changes on your screens.

### Added

- `OutboundDelete`: a plugin with `http` can send a DELETE request, to take down what it put on another service (#1762).
- `ItemMediaReader`: the addresses of the pictures and files used in a published article, for a plugin that sends it on whole (#1763).
- The testing kit answers for the site's AI with `ai()`, as `outbound()` does for other services (#1797).

### Fixed

- A plugin's field on an article can list its own choices, as the manifest's reference already said (#1764).
- Work a plugin queues while an earlier run with the same key is under way is no longer dropped, so the second of two quick updates to an article is sent too (#1775).
- In a plugin's tests, its notices can be sent in the test that enables it (#1772).

## [4.9.0] — 2026-12-26

Installs that fail say so where you look for them.

### Added

- **An install that failed stands at the top of Plugins or Themes,** with Try again and See why. So does one that is under way, that waits for your agreement, or that waits because the installer isn't running, with how to start it (#1751).
- **Undo the last change…** under More, on Plugins or Themes, whichever the change was for. It names what it undoes before it asks. It was called Roll back, and didn't say (#1751).

### Changed

- **The Install requests tab is gone.** The sources you saved are now where you add one: Add plugin or Add theme, under Advanced (#1751).

### Fixed

- Undoing a change goes back to the plugins and themes it was made from. After an earlier roll back it could go to the copy that had been rolled back (#1811).

## [4.8.0] — 2026-12-26

For plugin developers. Nothing changes on a live site.

### Added

- **Try the parts,** on a development site under Plugins › More: put a page together from the ready-made parts, see it as Teme draws it on a phone and a computer, and copy the PHP for it (#1789).

## [4.7.0] — 2026-12-26

Take your site with you.

### Added

- **Export, in Tools:** an administrator can take a copy of the whole site, or of only the writing, without a command on the server. Teme says about how big each is, asks for the password, and makes the copy in the background. The download comes to the inbox as one ZIP and is removed from the server after seven days (#1372).
- **A right of its own, Take a copy of the site,** which administrators have. Give it to another role with care: a copy holds every draft and everybody's email address. Each download is in the security log (#1372).

## [4.6.0] — 2026-12-26

Adding plugins and themes.

### Added

- **A page for adding a theme,** with each theme's picture and Install on its card. It was a panel at the side of Themes. After an install you are back on Themes, where the new theme is previewed or activated (#1758).
- **Topics to choose from** once the directory is long, such as Blog or Magazine and news, and twelve at a time with Show more (#1758).

### Changed

- **Browse, Upload a ZIP and From GitHub are tabs** at the top of Add a plugin and Add a theme, so none of them is far down a long page (#1758).

## [4.5.0] — 2026-12-26

Themes: one place to customise, preview and change them.

### Added

- **Activate a theme from its card,** without previewing it first. Teme always asks, and says what comes along before anything changes (#1750).
- **What you placed comes along:** contents of a region are copied to the region with the same name in the new theme. The old theme keeps its own (#1757).
- **A menu for every place:** choose one in the same question for a place that would show none (#1750).
- **A theme's new version shows on its card,** with what changed and a button to update, and the menu says how many are ready (#1754).

### Changed

- **Customise and Preview open the same editor:** the theme's settings beside your site, one group at a time. A theme you preview keeps your changes as you go, and visitors see nothing until you activate it (#1750).
- **Theme cards are two across,** so each picture can be read (#1750).

### Fixed

- **The preview's words are in your language.** Its panel was always in English, and pointed to a Menus section that wasn't there. The editor takes its place (#1755, #1756).
- **In a preview, places without a menu have names** a screen reader can tell apart (#1750).

## [4.4.0] — 2026-12-26

For plugin developers. Developer kit 1.39.0. Nothing changes for a site until its plugins use it.

### Added

- **Check a plugin before you release it:** `php artisan teme:plugins:check` with the plugin's folder. It lists what would stop a site using it, files its manifest names and doesn't have, and what people will be asked to allow, without running its code. The testing kit has it as `->check()` (#1790).
- **A warning about the version a plugin or theme asks for:** both checks say when `requires.teme` names Teme's own version instead of the developer kit's, which a later Teme would stop accepting (#1780).
- **An action for one of several things:** a table's row can offer Translate once for each language still missing, and the plugin is told which was chosen (#1788).
- **Two more kinds of column** in a plugin's table: how long ago something was, such as "3 hours ago", with its date behind it, and code, such as a path (#1788).

## [4.3.1] — 2026-12-26

Posts on a phone.

### Fixed

- **A post's card on a phone shows every column you have on.** An arrow opens them, each by its name: categories, tags, comments and plugins' columns. Before, it left out categories and tags and showed two of the plugins' columns at most. **Columns** is there on a phone too, and is the same choice as on a computer (#1796).
- **The card's lines no longer break apart.** The state and its date share one line, the author has the next, and Edit, Quick edit and Preview stand in one row (#1796).
- **The Add button of a repeating plugin setting** uses the plugin's own word, such as Add partner, instead of Add item (#1791).

## [4.3.0] — 2026-12-26

A plugin can have its own line in the menu, with its pages under it, and pages that change with what it knows. Developer kit 1.38.0.

### Added

- **A plugin in the part of the menu it fits:** Content, Structure or Manage, besides the top of the menu and under Plugins. Choose on its row in Plugins (#1794).
- **A plugin for everyone:** someone who manages plugins can show one in the menu of everyone who may use it. A plugin may ask for this when it is turned on; untick the box to say no. Each person can still move it or take it out of their own menu (#1794).

### Changed

- **A plugin's pages are in the menu or tabs on its page, never both.** With a line of its own in the menu, its pages are listed under that line, on a phone too. Under Plugins, or outside the menu, they are tabs (#1794).
- **Add to menu** replaces Pin to menu on a plugin's page. It puts the plugin where it fits, and is gone once the plugin is in your menu (#1794).

### For plugin developers

The handbook's new page, Pages from ready-made parts, has the whole list.

- **A page can ask your plugin what to show,** each time it opens and after a button on it is pressed. A plugin can offer Scan site first, and show what it found afterwards (#1787).
- **Ready-made parts for such a page:** headings, text with a button, bars, names and values, a picture, text to copy, and what stands where there is nothing yet (#1785).
- **Parts that arrange others:** two or three columns, tabs inside a page, and a part that folds (#1786).
- **`area.menu` says where your plugin fits** in the menu, and may be left out. An area without it was refused before, though the handbook said it changed nothing (#1792).
- **`menuForEveryone`** asks for your plugin's line in everyone's menu (#1794).

## [4.2.0] — 2026-12-26

A plugin's developer chooses how its forms look, and Teme still draws them. Developer kit 1.37.0: what plugins and themes are built on, called the plugin kit until now.

### Added

For plugin developers, the same in a plugin's settings, its records' forms and a repeater's items. A plugin that uses none of it looks as it did. The handbook's new page, How your forms look, has an example of each (#1784).

- **Fields side by side:** half or a third of a row, and always the whole row on a phone.
- **A heading, a note, a line or a picture** above a field.
- **Choices as a row of buttons or as pictures,** and a number as a slider.
- **A longer help,** behind a question mark beside the label.
- **A button beside a field,** such as Test it. The plugin is given what is typed, before anything is saved, and answers with a sentence under the field.
- **A control of the plugin's own** for one field. Teme still draws the label, checks the value and saves it.
- **A live preview** beside a section, drawn by the plugin as the values change.
- **A column at the side** in a record's form.
- **A switch in a table's row,** which turns the record on and off where it stands.

## [4.1.0] — 2026-12-26

Settings by subject, each page by itself. Plugin kit 1.36.0.

### Changed

- **Settings is one list, by subject:** Site, Content, Being found and followed, Security and access, and Advanced. A page shows only itself, without the list of every other page beside it (#1336).
- **Some pages have names that say what they hold:** Writing is Trash, Reading is Home page and lists, Discussion is Comments, Media is Uploads and images, People is Sign-in, and Management API is API tokens. Their addresses and every setting stay as they were (#1336).
- **Find a setting** knows a name written as one word, so "timezone" finds Time zone, and finds a page by the name it had before (#1336).
- **A plugin's settings show one section at a time,** saved together. A value that can't be saved opens its section (#1781).
- **A long list of choices,** such as every country, is a list to search, not hundreds of boxes (#1781).
- **A page that asks for your password** says so once, at the top, not under every field (#1781).
- **The plugin and theme directory's switch** is no longer listed in Settings. The directory itself stays in Add plugin and Add theme (#1336).

## [4.0.0] — 2026-12-25

A new menu, one page for every plugin, and menus that stay when you change theme. Plugin kit 1.36.0.

### Added

- **One page for every plugin,** opened with **Open** on its row in Plugins. Its own screens and its settings are tabs there. A plugin no longer puts anything in the menu, on Tools or in Settings, so ten plugins leave the menu as short as none (#1758).
- **Pin a plugin to your menu,** from its page: at the top of the menu, or under Plugins. Only your own menu changes (#1758).
- **Plugins shows for everyone who may use one.** Someone who doesn't manage plugins sees the ones they may open, and nothing to change (#1758).

### Changed

- **The menu is in three parts:** Content, what the site holds; Structure, what it is made of (Types, Taxonomies, Navigation, Regions and Themes); Manage, how it is run (Plugins, People, Tools and Settings). Tools and Settings list their pages on their own page, not in the menu as well (#1758).
- **The menu takes less room:** its lines are a little closer, closer still in a short window, and its foot is one row (#1758).
- **Settings holds Teme's own pages alone,** and a plugin's settings no longer show the list of Teme's beside them. Old addresses lead to the new place, and searching for a setting finds a plugin's too (#1758).

### Fixed

- **Your menus stay when you change theme.** Each place in the new theme with the same name as one in the old takes its menu, in every language, unless you had already chosen or emptied it. A preview shows them too. When a place has no menu, Teme names it (#1753).
- **On a phone, the menu stays open.** On every page but Home it closed itself as soon as it opened (#1777).
- **The arrow beside Tools and Settings,** which did nothing on their own pages, is gone (#1652).

### For plugin makers

- **Nothing to change.** `contributes.area.menu`, a page's `place` of `content`, `tools` or `settings`, and an area's `navigation` of `menu` are still accepted: everything they name is on your plugin's page. Links under `contributes.admin` are on its Shortcuts tab (#1758).

## [3.4.0] — 2026-12-25

A picture in Media opens large. Plugin kit 1.36.0.

### Changed

- **Choosing a file in Media opens it over the library:** a picture large, with every detail it had before beside it, or under it on a phone. Move to the file before or after with the arrows or the ← and → keys. Esc or the cross goes back to the library, to the file you had open (#1378).
- **A file's tile shows its title,** not its file name, which is in its details. The picker, where you choose a file, still shows file names (#1378).

## [3.3.9] — 2026-12-25

Fixes only. Plugin kit 1.36.0.

### Fixed

- **Signing in costs the server half as much.** Teme checked each password twice. With ten people signing in at the same moment on one CPU, the slowest now waits 5.6 seconds, where it was 8.5 (#1071).
- **The first email about a backup problem** says there is a problem with the backups, not that they are failing, which one missed backup isn't (#230).

### Documentation

- **The sizing guide** says what one CPU gives you: pages a second and sign-ins at once, measured on this release's image (#1072).

## [3.3.8] — 2026-12-25

Fixes only. Plugin kit 1.36.0.

### Security

- **PHP 8.4.29.** The image moves to serversideup/php v5.2.9, whose PHP carries fifteen security fixes. One applies to Teme's image as shipped: uploads broken off halfway left files that could fill the disk (#1401).
- **A flood of made-up reports about the public site's security policy** can no longer push out the real ones, and Status says when their table is full (#148).
- **The tools that build and check the admin** are updated past their known advisories. None of them is part of a site (#164).

### Fixed

- **The Coolify guide** says which files the recipe needs beside it, and how to give their places to a pasted file (#245).

## [3.3.7] — 2026-12-25

Fixes only. Plugin kit 1.36.0.

### Fixed

- **An item with no title can't be published or scheduled.** It went live with an empty heading and an empty link on every list. A draft may still have none, and one already live without a title can still be updated (#1217).
- **Restoring an old version** says "Version restored." (#211).
- **The site's default social image and its icon** get their sizes when chosen by someone who may change that setting but not edit the image (#74).
- **No category or tag is saved in a taxonomy someone deletes at the same moment,** and a type that can't be used keeps the taxonomies it names (#173).
- **A plugin linked from a path repository** is read again when its code changes, not only its manifest (#102).
- **Whether a theme works with this Teme** is asked each time, not when the image was built, before it had its version (#92).

## [3.3.6] — 2026-12-25

Fixes only. Plugin kit 1.36.0.

### Fixed

- **Changing your email address asks for your password on the page,** and keeps what you typed. So does saving a sensitive setting's words in other languages (#25).
- **An update on Stackstead no longer says it failed when it went live.** When Stackstead starts the deploy but its answer is lost, Teme asks again and follows that deploy (#904).
- **A value typed in a field that is then removed** is kept while only an autosave holds it, so restoring the field finds it (#56).
- **Comparing two versions of a very long article** no longer runs out of memory (#50).
- **An edited paging link** opens a list's first page. It could give an error, or the last rows (#63).
- **Searching by title** no longer says nothing matches while the answer is on its way (#48).
- **"Compare with the published version"** shows only when there is one (#47).
- **A document save the server refuses** is in the log: who, which item, where and why, never its words (#44).

## [3.3.5] — 2026-12-24

Fixes only. Plugin kit 1.36.0.

### Fixed

- **An item whose type is no longer public** answers "not found" at its address, and links to it in articles become plain words (#146).
- **Importing a types file can't change what stored values mean.** Where a stored field can't be read and items hold values of its kind, a field of another kind is refused (#179).
- **The Cloudflare guide** says to set Browser Cache TTL to Respect Existing Headers. Without it, readers can keep an old page for four hours (#235).
- **The troubleshooting guide** says how to keep the workers' logs on Dokploy and other Swarm platforms, where they vanish within hours (#236).
- **The plugin handbook** covers labels in other languages, the types a plugin's own hooks declare, and Teme's own style settings (#368, #479).

## [3.3.4] — 2026-12-24

Fixes only. Plugin kit 1.36.0.

### Fixed

- **Media says how many items use a file.** A published post that uses a picture counted twice; it counts once now (#76).
- **Two people moving categories at the same moment** can no longer put each inside the other, which would have hung the pages that read the tree (#157).
- **Deleting a person ends their password link,** so it can't open a later account with the same address (#156).
- **Wrong setup codes on a new site are in the security log,** one line an hour for each address, with a count (#190).
- **Searching the admin for someone you invited** opens People at Invited, where they are listed (#154).
- **Content › Regions** says Scheduled for a region waiting for its time, and "at most 1 block" (#90).
- **Saving an imported date field without changing it** says nothing changed, and no longer clears the page cache (#176).

## [3.3.3] — 2026-12-24

Fixes only. Plugin kit 1.36.0.

### Fixed

- **A plugin's sections read its data only when they use it,** and a plugin's translated words are read from disk once a request, so screens with plugins do less work (#421, #427).
- **A plugin's suggestions in the editor** lose hidden control characters and marks that reverse the direction of text before you see them (#443).
- **A theme's regions and their groups** show in your language in the admin, where the theme has the words (#803).
- **The guide to AI in plugins** says what `standing()` checks and what only `ask()` does (#401).

## [3.3.2] — 2026-12-24

Fixes only. Plugin kit 1.36.0.

### Fixed

- **An update waits for a database that is still starting,** up to 45 seconds, where it refused at once and had to be tried again. A real fault still refuses at once (#1353).
- **The Featured posts card** offers only the kinds of item readers can see, and says "Latest 1 post" for one (#350).
- **Backups** says it is tidying up, not removing your backups, while it clears the ones your keep rule no longer needs. Each backup says that restoring runs at the server, in place of "Soon" (#987).
- **The theme handbook** covers what two theme builders had to find out for themselves (#379, #389).

## [3.3.1] — 2026-12-24

Fixes only. Plugin kit 1.36.0.

### Fixed

- **Scrolling a long list is smooth again.** Each step of a scroll made the browser restyle every row; now only the headings move (#1365).
- **On a site with several languages, a page's breadcrumb trail** starts at the home page of its own language, and says Home in it (#1422).
- **An import of chosen categories says how many posts and pages are coming,** counted one by one, not from the older site report (#1357).
- **The count on Tools in the menu** sits beside its arrow, not under it (#1332).
- **`teme:plugins:schedules` shows each plugin's code,** which `teme:plugins:run-due-schedules` asks for (#418).
- **Two pages of the theme handbook** said the opposite of what Teme does, on sorting lists and on custom HTML in a region (#1408).

## [3.3.0] — 2026-12-24

The editor says what your readers will see, takes a picture you paste, and tells you what to do once an article is live. Plugin kit 1.36.0.

### Added

- **Paste a picture into an article, or drop one on it.** It goes in where you put it, and into Media. A picture Teme has already is used again (#1370).
- **After publishing, a card shows the live article** with its picture and address: view it, copy its link, or share it on WhatsApp, Facebook, X or LinkedIn (#1377).
- **Take an article off the site** from the editor, under More settings (#1377).

### Changed

- **On a live article the buttons say what readers see:** Update the live post, or Save, not live yet. A line above says whether there are changes readers can't see (#1377).
- **The side panel starts calm.** When, address, visibility, comments, author, categories and tags are in view; checks and outline are folded, and the template, history and trash are under More settings (#1377).

### Fixed

- **Updates, Page cache and a plugin's record pages** showed their name twice (#1425).
- **The screen shown while Teme updates** had a scroll bar with nothing to scroll (#1424).
- **A file dropped beside the article** opened in place of the admin (#1370).

## [3.2.0] — 2026-12-24

The lists of posts and pages, redrawn: they always fit the window, remember how you left them, and let you edit everything that matches at once. Plugin kit 1.36.0.

### Added

- **Your filters and order are kept** when you come back to a list (#1375).
- **Save filters under a name.** The name shows above the list, for you only, and one press brings those items back (#1375).
- **Edit every matching item, not only trash them.** The number is said first, and it runs in the background (#1376).
- **Undo after moving items to the trash,** for one page of them or for every match (#1376).
- **Any number of rows on a page, from 1 to 100,** typed at the foot of the list, for every list in the admin (#1363).

### Changed

- **Posts and Pages no longer scroll sideways.** A column with no room is written under the title (#1364, #1382).
- **Select all says how many items match** when a search or a filter is on (#1376).

### Fixed

- **Select all on a list sorted by views** stopped after a hundred items (#1376).

## [3.1.0] — 2026-12-24

Themes can show more of what the site already knows: its social links, its writers, its counts and its pictures' colours. Plugin kit 1.36.0.

### Added

- **Social links have a place of their own** in Settings › General. A theme draws them with their icons, and when Search and social says who the site represents, search engines are told the accounts are theirs (#1345).
- **A menu item can carry a few words** under its label, for a theme to draw (#1312).
- **A theme's or plugin's card can ask for a post or page,** found by its title. It follows the item when its address changes (#1409).
- **For themes, the site's writers** in one list, with their picture, role, links and how many items they have published (#1404).
- **For themes, how many published items** a category, a tag or the whole site has (#1405).
- **For themes, an article's opening words** when nobody wrote an excerpt (#1406).
- **For themes, the category a Featured posts card lists,** so its heading can link there, as the default theme's now does (#1403).
- **For themes, a picture's main colour,** for a card or a header that takes its colour from its photo. Pictures already in the library are read a few at a time after the update (#1215).

### Fixed

- **A menu link to Pinterest, WhatsApp or Telegram** is known as a social network, so a theme can give it its icon (#1407).

## [3.0.0] — 2026-12-24

A new look for the admin begins: Plugins, Add a plugin and Tools say how things are, and put the next step beside it. The other screens follow through 3.x. Nothing a plugin or theme uses changes, and what works on Teme 2 works here. Plugin kit 1.35.0.

### Added

- **Teme tells you when a plugin has a new version,** on its own row with what changed and one button, and with a count in the menu. **Update all** brings them one after another, and you can leave the page (#1373).
- **A new version that asks for more access waits for your yes** while the version you have carries on. Before, the new version went in first and the plugin stopped until someone agreed (#1373).
- **Go back** to the version before, after an update (#1373).
- **Turn several plugins on or off at once,** or every one, to find which causes a fault. One button turns them back on (#1373).
- **Add a plugin is a page of its own.** It opens on Teme's directory, with each plugin's pictures, what it may do and what is new. **Upload a ZIP** and **From GitHub** are beside it: GitHub needs only the address (#1374).
- **An install ends with turning the plugin on** (#1374).

### Changed

- **Tools says how each tool is doing,** and puts what needs you first with the button that deals with it. Back up and clear the page cache from there (#1379).
- **One Uninstall,** with a tick for deleting the plugin's data too, in place of Remove, Uninstall, Remove its data and Forget (#1373).
- **Plugins are on or off.** The admin no longer says enabled and disabled (#1373).
- **An update runs a plugin's own database changes by itself** (#1373).

### Fixed

- **A plugin or theme that says it works with Teme 2 keeps working on Teme 3** (#1410).

## [2.14.0] — 2026-12-24

You choose which comes first where plugins share a place.

### Added

- **Move a plugin's part up or down** from its own **⋯** menu, on lists, in a file's details, on Settings pages and on any other screen. Everyone sees the new order, and the message that follows can undo it (#1362).
- **An Order section in Provider choices** lists every place where plugins' parts meet, with the tools beside an article and the picture picker's tabs (#1362).

## [2.13.0] — 2026-12-24

A plugin can bring its own version of a whole screen, and add a part to any screen. Plugin kit 1.35.0.

### Added

- **A plugin can offer its own version of a screen:** Home, a list, Media or Comments. An administrator chooses it in Provider choices, anyone can look at Teme's own at any time, and Teme's comes back by itself if the plugin's breaks (#1362).
- **A plugin can add a part to any screen of the admin,** above it, below it or beside it (#1362).
- **A plugin's part can stand above or below** a list, a file's fields and a Settings page, not in one fixed place (#1362).

### Changed

- **A plugin may have up to fifty pages and parts,** up from ten (#1362).

## [2.12.0] — 2026-12-24

Plugins can step in at more moments, and hear about more of them. Plugin kit 1.34.0.

### Added

- **A plugin can stop an item going to the trash,** and say why (#1362).
- **A plugin can refuse an upload** by what the file is, such as a picture that is too small, and fill in a new file's title, alt text, caption and credit (#1362).
- **A plugin can change a menu's links as a page is drawn,** held to a menu's own rules (#1362).
- **A plugin can change a reader's search words and the order of the results** without bringing a search engine of its own (#1362).
- **A plugin hears when a person's profile or role changes, when they are suspended or deleted, and when a menu is saved or deleted** (#1362).
- **The plugin testing kit schedules, restores and deletes items, uploads files, and leaves and moderates comments,** so a test can check how a plugin reacts (#480).

## [2.11.0] — 2026-12-24

Plugins can draw their own parts on more of Teme's screens. Plugin kit 1.33.0.

### Added

- **A plugin can draw its own panel on Home.** Move, resize or hide it in Customise, like any other panel (#1362).
- **A plugin can add a part above a list,** such as posts nothing links to. Fold it, and it stays folded (#1362).
- **A plugin can add a part to a file's details in Media,** and it knows which file is open (#1362).
- **A plugin can add a part under one of Settings' own pages** (#117).
- **A plugin's pages can open under its name in the menu** instead of as tabs (#1180).
- **A guide to plugins and themes for the people who run a site:** adding one, what it may do, switching it off, and changing the look.

### Changed

- **The developers' handbook fills gaps plugin builders reported:** every article and comment hook, badge colours, what an answer's headers look like, the order of a multiple choice, and running two sets of tests at once (#479, #368, #367).

## [2.10.0] — 2026-12-24

Plugins can draw their own parts inside the editor and the picture picker. Plugin kit 1.32.0.

### Added

- **A plugin can have a pane of its own beside the article,** opened from Tools or kept on the bar. It reads what you are writing, changes it, and every change can be undone (#1028).
- **A plugin can open a full screen from its pane,** for work that needs the room. Teme draws its bar, and closing it asks first when something isn't applied yet (#1028).
- **A plugin can draw the control for its own field** in an article's details. Teme keeps the label, the help and the saving (#1028).
- **A plugin can add a tab to the picture picker** and bring a picture from there into the library (#1362).

A part that breaks shows one line that names its plugin, and the article stays as it was.

## [2.9.1] — 2026-12-24

Security updates for the packages Teme is built on. There is nothing new to learn, and nothing changes on the screen.

### Security

- **Symfony, Laravel, Fortify, Guzzle, CommonMark and others are on versions with their published security fixes** (#1384). Updating is recommended for every site.

### Fixed

- **Teme's own nightly checks run again,** so a security fix in a package Teme uses is noticed the day it comes out (#1386).

## [2.9.0] — 2026-12-23

For people who build plugins: test them more fully, hear when a card is placed, and send to an address a person types. Plugin kit 1.31.0.

### Added

- **A plugin's records can hold an address of their own,** such as each webhook's endpoint. The record saves, and the plugin reaches the address once someone who manages plugins agrees to its host, with their password. A plugin's Details and access lists the hosts it may reach, each with who agreed, and **Remove** (#469).
- **A plugin hears about its own cards.** With `CardsSaved` it is told which of its cards were placed, changed or removed when an article is saved (#1116).
- **The plugin testing kit does more.** A test can publish an article with cards in it, run a job's second or third try, answer outside calls by path or by what was asked, and use the plugin's own classes before it starts (#1141, #684, #366).

### Fixed

- **A plugin that fails to start says where.** The Plugins page names the method and the line, not only the message (#365).
- **An article open while its import brings pictures in no longer says someone else changed it.** The editor takes the pictures and goes on saving (#1361).
- **The buttons in a box stay inside it** when their words are long (#1360).

## [2.8.2] — 2026-12-23

The same pages, the same panels, on every screen of the admin.

### Added

- **Page numbers on every list.** The inbox, and Jobs, Redirects, Not found and AI activity under Tools, now say how many there are and go to any page, as Posts and Comments do (#1070).
- **Media has page numbers in its list, and Load more with a count in its grid,** so you can see how many files there are. The picture picker follows the grid (#1350).

### Changed

- **Every side panel is the same panel.** Only its middle scrolls, a long word wraps, and its buttons stay in view with the main one last. Comments, redirects, connected accounts, site code, fields, AI activity, site status and the panels for adding a plugin or theme are among those that moved (#1349).
- **Closing a panel with unsaved changes asks first,** where its buttons are (#1349).

## [2.8.1] — 2026-12-23

A simpler Updates page, that doesn't stand still.

### Changed

- **Tools › Updates shows one thing at a time.** Before an update: what is new in a few lines, and **Update now**. While it runs: one screen that says so, with no steps and no bar. Afterwards: that it worked, and going back. The rest is under **Technical details**, and every release's notes are on GitHub (#1338).
- **The password is asked in place** when you update, instead of on another page (#1338).

### Fixed

- **The page no longer looks stuck during an update.** It gives up a question the restarting site leaves unanswered and asks again, opens the result by itself, and says so after ten minutes without an answer (#1337).
- **A site connected after its file was imported opens its plan.** It opened the old import's report, so the live import and its choice of categories couldn't be reached (#1351).
- **A refused deploy says why.** It named only how many errors there were. It now says what the first one is and how to put it right (#1339).

## [2.8.0] — 2026-12-23

More for plugins: stock photos in the picture picker, and articles from outside writing tools. Plugin kit 1.30.0. Teme SEO 1.3.0.

### Added

- **Narrow a stock photo search.** A photo plugin can offer up to four filters beside its search box, such as shape, collection or licence. The pictures follow as soon as you choose (#1289).
- **No picture twice.** A stock photo you brought in before says **In your library**, and choosing it uses the copy you have (#1291).
- **Several photo services at once.** A plugin can ask up to eight services at the same time, so results come sooner (#1292).
- **Plugins can put an article that exists in review** (#1299), make one private or public again and read which it is (#1306), and give a new article their own values from its first revision (#1300).
- **Plugins can set a featured image from its ID** (#1301), and link to where an article is edited (#1302).
- **A plugin can do more with another without needing it.** It names the other under `worksWith`, and can be enabled with or without it. Teme SEO's **Target keyword** can be set this way by a plugin that brings articles in; one already there is never replaced (#1303).
- **For scheduling plugins:** the waiting list can be read furthest scheduled first (#1309), and without what visitors sent (#1310).
- The testing kit runs a plugin's management API tools (#1304).

### Fixed

- **Menus can be renamed again.** After an item was moved or removed, every letter typed in a label sent the cursor to another item (#1346).
- **Nothing cut off in Add an item.** A long title pushed the last tab and the end of the search box out of the panel (#1347).
- **A photo plugin says what is wrong.** When it needs a key or its daily limit is used up, the picker says so, instead of saying the plugin didn't answer in time (#1290).

### Database

- New table `media_source_items`: which library file each stock photo became. No existing data changes.

## [2.7.1] — 2026-12-23

Fixes for plugins, found by building real ones.

### Fixed

- **A plugin can use the keys and downloads the handbook offers.** One that asked for its secret store, for large downloads or for AI runs with tools was refused, so none could use them (#1316).
- **Changing an article's categories keeps its tags.** A plugin that set only the categories also removed the tags, and the other way round (#1305).
- **Pictures from Wikimedia, and from collections that redirect.** Teme names itself when it fetches a picture for a plugin (#1295), and follows a redirect to another site you agreed to (#1296).
- **A refused change says which value was refused,** so a plugin can try another address when one is taken (#1298).
- **The list of waiting articles is as quick with 200 items as with five** for a plugin that reads it (#1308).
- **`teme:plugins:enable` says every permission in words,** the same ones the Plugins page shows (#1297).
- **Copy works on a site without https,** and says so when it can't. A new API token's Copy button did nothing there (#1315).
- **The handbook says a plugin's translations are loaded,** as they are (#1293).

## [2.7.0] — 2026-12-23

Bring only the categories you want from WordPress.

### Added

- **Import posts from chosen categories.** On the import's plan, under Posts, choose **Only the categories I choose** and tick them. It works for a live site and for an export file. Only the pictures, comments, people and tags those posts and your pages use come with them. The report says what was left, and **Bring more categories** adds others later (#1325).

### Fixed

- **The logo and icon come with pictures brought later.** With **Bring the articles first, then the pictures**, the old site's logo, icon and default social image were never set (#1327).

### Database

- New table `import_chosen`: what an import of chosen categories brings and leaves. No existing data changes.

## [2.6.0] — 2026-12-23

Suggestions in the editor are quicker to use, and a plugin's card is filled in in one place. Plugin kit 1.29.0.

### Added

- **Use several suggestions at once.** In a plugin's panel in the editor, tick the suggestions you want, or **Select all**, then use or discard them together. The article shows where each link would go. One **Undo** takes them all back, and one that can't be placed stays and says why (#1157).
- **Change a link's words first.** Where the plugin allows it, − and + make a suggested link one word shorter or longer before you use it (#1188).
- **Answers of the plugin's own.** A suggestion can carry an answer such as "Never suggest this page" (#1188).

### Changed

- **A plugin's card shows its fields once in an article.** A card with three fields or fewer is filled in in the article. One with more is filled in in the side panel, and the article shows one line about it. A plugin can choose either for its card (#1150, #1152).

## [2.5.0] — 2026-12-23

Clearer pages for plugins: named once, listed at the side, with reports to read. Plugin kit 1.28.0.

### Added

- **A plugin's pages as a list at the side.** A plugin with many pages can list them beside its content, under headings and with counts, such as "Broken links 2". On a small screen they are tabs, as before (#1186).
- **Reports to read.** A plugin's report, such as one post's links, opens to be read: no Save, no Add, and nothing to type in (#1187).
- **Several counts in one column.** A plugin can show small counts with icons in one column of the Posts list, each opening its report. Pointing at one says what it is (#1185).

### Changed

- **A plugin's pages say where you are, as Teme's own do.** The top of the page reads "Content / Links / Link report" (#1191).

### Fixed

- **A plugin is named once.** One that names its pages after itself showed its name three times at the top (#1191, #1192).

## [2.4.0] — 2026-12-23

More for plugins to work with: links between posts, reviews, and the site's languages. Plugin kit 1.27.0.

### Added

- **Links between posts, for plugins.** A plugin that reads your content can see which published posts and pages link to which, and find those nothing links to, without reading every one (#1189).
- **News of reviews.** A plugin can hear when an item is sent for review, approved or returned, so an outside editorial tool stays up to date (#1220).
- **When something was first published.** Plugins see the date for every published item, not only for those published while they were on (#1221).
- **A plugin's own values on published posts.** What a plugin keeps on a post, such as its keywords, can be read from the published version too (#1153).
- **The site's languages.** Plugins, and services with a management API key, can ask which languages the site has (#1214).

### Fixed

- **No period menu where it does nothing.** A plugin can say its figures are about now, such as how many posts are waiting. Its page then shows no period menu and no dates (#1156).

## [2.3.1] — 2026-12-23

Fixes for plugins and themes. Plugin kit 1.26.0.

### Fixed

- **A plugin's card in an article can be filled in.** A field that offers a list of choices was always empty there, so a card that needs one couldn't be finished (#1139).
- **A suggested link goes in the right sentence.** When a plugin gives the sentence with its suggestion, typing above it before you choose **Use** no longer moves the link to another place; if the sentence is gone, nothing is changed (#540).
- **Plugin tables can say "Post", not "post".** A plugin can name a content type in its tables by its real name (#506).
- **Publishing a design checks it again.** When a theme update has taken away an option your draft uses, publishing says which setting to choose again instead of keeping a value the theme doesn't know (#85).
- **A theme in a folder loads its own view code.** It worked only once the theme was installed as a package. One whose code can't be read is marked broken, and the rest of the site carries on (#1218).
- **Two themes can't share a region by accident.** A theme's code can no longer hold two hyphens together or end with one. A theme with such a code shows as broken until it is renamed (#81).

## [2.3.0] — 2026-12-23

Find people faster, and settings that can't do anything right now say so.

### Added

- **Search for people.** People has a search box: type part of a name, email or username and the list follows as you type (#1209).

### Changed

- **Every role is in one list.** People keeps the tabs All, Suspended and Invited, and a list beside the search shows one role at a time, so it stays tidy however many roles a site has. Addresses saved for a role's old tab still work (#1209).
- **Settings that do nothing are greyed out.** While **Discourage search engines** is on, the switches that hide one kind of page, and the llms.txt guide, are greyed out. In **Settings › Discussion**, so are asking for a website while only signed-in people may comment, and approving returning commenters while every comment waits. Each keeps what you chose (#1199, #1202, #1203, #1204).
- **Clearer words in Settings › Search and social.** Each switch says what happens to the pages and to the sitemap (#1199).

### Fixed

- **People and Connected accounts show their name.** It was missing from the top of both pages (#1288).
- **The sitemap part "Archive pages" has its right name.** Plugins that list the sitemap's parts showed it as "Date archives", which are never in the sitemap (#1287).

## [2.2.0] — 2026-12-23

A clearer Quick edit with the picture first, and a warning before a short password is used.

### Added

- **A warning for a short password.** A new password under 8 characters now says it's easy to guess, and is used only once you tick **Use this short password anyway**. It applies on the setup page, an invitation, a password reset and **Account › Security**, never at sign-in (#1241).

### Changed

- **Quick edit is laid out in groups, the picture first.** The featured image sits beside the title: choose it to pick or replace the picture. The other fields fall under two headings, one for the item and one for sorting. The item's state and last change show at the top, and the footer has a link to the editor (#1234).
- **Shortest password can be left empty.** In **Settings › People**, an empty box means no minimum. Set a number to refuse anything shorter (#1241).

### Fixed

- **The × on a chosen category or tag works.** In Quick edit, and wherever the same picker is used, it did nothing (#1282).
- **The menu editor can be translated.** Its words, and those of its **Add an item** panel, were fixed in English (#1260).
- **A plugin table's filter reads right.** With nothing chosen it says "Status: all" instead of "All status" (#1273).

## [2.1.0] — 2026-12-22

What plugins need to bring their own data and show clearer pages: plugin kit 1.25.0. Teme SEO 1.1.0, with a target keyword for each post, is built on it.

### Added

- **A plugin can bring its own values on imported posts.** When a WordPress site is imported, a plugin can fill in what it keeps on each post, such as a target keyword, without giving a published post unpublished changes. It never replaces what someone typed in Teme (#1219).
- **Open in the editor.** A plugin's form for one of your posts or pages can open that item in the editor, for people who may edit it (#492).
- **Notices that know the plugin's settings.** A plugin's page can show a notice only while a setting needs it, so it no longer asks you to connect what is already connected (#497).

### Fixed

- **A plugin's report can leave out Add.** Its page then offers no Add button, where nothing can be added (#496).

## [2.0.4] — 2026-12-22

A People list that stays quick on a large site, side panels that fit a short window, and clearer words.

### Fixed

- **People comes in pages.** The list shows your own number of rows a page, set in your preferences, instead of loading everyone on every visit. After changing a role or suspending someone, you stay on the page you were on (#1210).
- **More side panels fit a short window.** In Settings › Languages, a plugin's settings import and a menu's Rename panel, the fields scroll and the buttons stay in view at the bottom (#1226).
- **Plugin forms refuse impossible numbers and dates.** A number too large to store, a date in words such as "tomorrow", and a date that doesn't exist now show an error under the field (#428).
- **The comment form's privacy line is right for signed-in people.** It no longer says their website is shown, since they're never asked for one (#1258).
- **A plugin's card is described correctly in an article.** The description no longer says it's for a theme's regions (#1259).
- **A release no longer appears before its image.** A new version's page is published only once its image is, so a site is never offered an update it can't install, and a refused upload is tried again (#1264, #1266).

## [2.0.3] — 2026-12-22

Never available: its image couldn't be published. Everything in it is in 2.0.4.

## [2.0.2] — 2026-12-21

Bringing a site, made clearer after the first real move, and Teme's own words for every form's problems.

### Added

- **Use this copy as the real site.** On a copy brought from a backup, the banner offers **Use this copy as the real site**. It asks for your password, says what starts (email, the schedule and search engines) and that nothing on the site changes, then makes the copy the real site as it is, with no second restore. Use it when nothing was written on the old site since. Afterwards, set backups up in **Tools › Backups**, in a folder of their own (#1251).

### Changed

- **Make this the real site is now Bring the newest backup**, which says what it does: it brings the old site's newest backup over the copy, with anything written there since (#1251).
- **Find your backup fits the screen and says where each value is.** The fields sit in two columns, each with a line saying what goes in it, and the page links to a new guide section, **Where to find each value**. While Teme looks, the page says so (#1248, #1249).
- **The progress page follows the approved design.** It says whether the site is coming as a copy or as the real site, gives the step and a bar, and lists each step with what the backup holds (#1250).

### Fixed

- **The storage address works as providers show it.** `https://` is added for you, instead of the address being refused (#1247).
- **A stopped move keeps your choice.** After changing the storage details, **Is this the one?** keeps "The real site, from now on" if you chose it, instead of going back to a copy (#1246).
- **No more browser bubbles.** Every admin form shows a field's problem as Teme's line under the field, in the admin's language, never the browser's own bubble. After a save with a problem, the cursor goes to the first field to fix. A setting's problem names it by its label (#508).

## [2.0.1] — 2026-12-21

Passwords of any length, and plugins that appear as soon as they're installed.

### Changed

- **No shortest password by default.** Settings › Security › Shortest password is now 1, any length, instead of 15, and a site can set 1 to 64. A site that never changed it allows any length from this release; one that chose its own length keeps it. Leaked passwords are still refused, and nobody's current password changes. The password fields say nothing of length unless the site sets one (#1239).

### Fixed

- **A plugin or theme installed from the directory appears without a reload.** When its install finishes, the Plugins or Themes page reads its own list again (#1212).

## [2.0.0] — 2026-12-20

Bring your site to a new server from its setup page, with no terminal: the first piece of 2.x, "Running and moving the site". From this release the plugin kit keeps its own version: Teme 2.0.0 · plugin kit 1.24.0. Nothing a plugin or theme uses changes.

### Added

- **Bring a site I already have.** On a new server's setup page, after the setup code, choose **Bring a site I already have**. Give the S3 storage the old site's backups are in, its access key and the recovery key, and Teme lists the backups there, newest first. **Is this the one?** shows what the chosen backup holds: its content, pictures and files, people, theme, plugins and saved keys, any plugin Teme can't fetch by itself, and whether the backup needs a newer Teme. Then the move runs in the background, so the page can be closed, and shows each step. Sign in afterwards with the same email and password as on the old site. The storage keys and the recovery key are used for the move only: they're never kept, logged or shown again. If the move stops, **Try again** keeps the backup and the choice, and asks for the keys again (#1224, #232).
- **A copy, to check first.** A site brought as a copy sends no email, publishes nothing on a schedule, takes no backups, makes no outside call for the site (plugins, AI, the fediverse, connected accounts and the rest) and stays out of search engines, so the old site stays the real one. A banner on every admin page says so (#1224).
- **Make this the real site.** On a copy, the banner's **Make this the real site** brings the old site's newest backup here again, as the real site, after saying what it replaces. It asks for your password, then the storage details and recovery key again (#1224).
- A guide for operators: **Bring a site from a backup** (#1224).

### Changed

- **Teme's version follows the product, and the plugin kit has its own.** The first number starts a new theme of work, the middle number brings another piece of it, and the last number is for fixes. The plugin kit (`teme/contracts`) is versioned on its own, by what plugins and themes rely on, and the release notes name both (#1183).

## [1.24.7] — 2026-12-20

Fixes to the list panels and the Discussion settings' words.

### Fixed

- **Quick edit and the category and tag panels fit a short window.** Their fields scroll under the heading, and Save and Cancel stay in view at the bottom. Before, the panel stopped partway down, and its lower fields and Save were out of reach. Quick edit's title box now grows to show the whole title; Enter still saves. The fields line up with the heading (#1216).
- **Settings › Discussion says what each switch does.** "Only signed-in people can comment" no longer says readers can't have accounts yet (#1206), and both comment emails say who gets them and that each person can turn them off (#1207).

## [1.24.6] — 2026-12-20

A fix for restoring onto a new server.

### Fixed

- **A restore onto a new server accepts a site with plugins or themes installed from the admin.** It refused, because the new server didn't have them yet. Now the plan notes them, the restore goes ahead, and the plugins and themes are asked for again afterwards, as before. Until the site's theme is installed again, the public site shows Teme's plain fallback pages. A theme or package that came with the site's own image still stops the restore, and now says so (#1223).
- **Restoring and moving** gives a complete command for S3 storage, and the restore's questions in the order they come (#1223).

## [1.24.5] — 2026-12-11

Fixes to backups and restores, sitemaps and the menu editor.

### Fixed

- **A restore and a deploy say which one is running.** A second restore was told a deploy was running, and a deploy that met a restore said another deploy was running. Each now names what it met. A restore also checks that it still holds the deploy lock before it drops tables the backup lacks and again before it restores the database, and stops safely if it doesn't (#231).
- **A restore's report counts the secrets that would not open**, not the number of kinds of secret Teme keeps (#225).
- **The sitemap index shows a new part at once.** A type's first published item, or a site's first archive, term or author, now refreshes the stored index instead of waiting for it to expire (#136).
- **Menus:** after Remove, keyboard focus moves to the next item, else the one before, else its parent, and to Add an item once the last item is gone (#153).

## [1.24.4] — 2026-12-11

Fixes to plugin cards and panels in the editor, the Fields page and the backup commands.

### Fixed

- **Plugin cards in the insert menu** show their own icon instead of a square (#1149), and their own description followed by the plugin's name, without a stray dot (#1148).
- **A plugin card's select** shows its default until something is chosen, and a choice made in the card or in its side panel sticks (#1151).
- **Editor panels:** a plugin's action no longer says it "has no saved message for this article yet" above fields its defaults fill in (#1159).
- **The Fields page** reads who removed each removed field in one query, not one per field (#178).
- **Backup commands:** `teme:backup:destinations add` and `change` each say why they need a person at the terminal, `change`, `test` and `remove` say to name a place when none is given, and the SFTP step shows its "Press Enter" prompt (#222).

## [1.24.3] — 2026-12-11

Fixes to updates, deploys and the daily clean-ups.

### Fixed

- **An update no longer waits an hour when the deploy ran but its record is missing.** The deploy step finishes once the site has answered with the new version three times in a row, the step is at least five minutes old and no deploy is still running. The step then says that the record is missing and no backup is named (#242).
- **Updates on Dokploy say what refused them.** A refused key, and a proxy or Cloudflare blocking the request, each get their own message instead of all reading "Dokploy refused the token" (#241).
- **The first `teme:deploy` on an empty database no longer prints a database error** about the request gates. The error named the database's host. A real failure to compile the gates still says so, with the address hidden (#1160).
- **The daily clean-ups each take one chunk a run**, as meant, for AI activity, the inbox, jobs and erasing old comment addresses (#266).

## [1.24.2] — 2026-12-11

Fixes to the admin screens, the editor's plugin panels and plugin data.

### Fixed

- **Request buttons show they are working the moment they are pressed.** A second press no longer sends the request again (#560).
- **A password prompt says why the server refused**, when the reason isn't the password, instead of showing nothing (#260).
- **A new password's length is counted as it is typed**, under the field, so its minimum is clear before saving (#544).
- **Content lists:** scrolled sideways, the other headings no longer paint over the pinned Title heading (#1134).
- **Settings search shows a plugin's settings in the site's language**, as the plugin translates them (#417).
- **Tools › AI activity:** a plugin's task with the same name as one of Teme's no longer mixes into the Task filter (#404).
- **A draft's snapshot for a plugin names only the translations the person may see** (#407).
- **A plugin's chart series named "label"** is kept apart from the row's own label (#429).
- **Editor:** plugin panels have padding inside their pane and their progress line isn't cut off (#507), and a plugin's suggestion no longer says its phrase is gone from the article while it is still there (#1144).
- **A post's page reads its categories and tags once**, not twice (#1124).

## [1.24.1] — 2026-12-11

Fixes to imports, address rebuilds and a few admin screens.

### Fixed

- **Import from an export file brings plugins' data.** A Teme plugin that imports another plugin's data now brings what it kept on posts from the export file too, as it does from a live site. The report says what only the live site can give, and when the file must be uploaded again because the plugin was turned on after it was read (#969).
- **The import plan counts custom types Teme has as coming across.** A custom type or taxonomy Teme has a type for was listed under Not imported, and counted in the warning about custom-type addresses, though it comes across. The live-site import guide now says which custom types come across (#1099, #971).
- **An address rebuild that a stopped worker left stalled carries on.** Teme picks it up again where it stopped within a few minutes, and Status shows a banner when a rebuild hasn't moved for 15 minutes, saying whether it carries on by itself or needs starting again from Settings › Addresses (#927).
- **The media details open faster.** A file's details and the pages that use it are asked for at once (#1069).
- **Settings at a phone's width:** the Settings groups label keeps enough contrast while its button is hovered (#1108).
- **Content lists** no longer show Columns on an empty list (#672).
- **Choose an image:** the filters stay on one line beside the details (#673).
- **Editor side panel:** with no categories yet, "None yet." and + Add line up with the Categories label (#675).

## [1.24.0] — 2026-12-10

AI that can use tools: a plugin's assistant can look through the site and propose new drafts and changes, and nothing changes until the person uses them. The contracts are at 1.24.0.

### Added

- **AI runs with tools.** A plugin can run an AI task that needs `tools` from a queued job (`SiteAiRuns`, `AiRun`, `AiRunAnswer`). Over several rounds the model may search the site's posts and pages, read one, list a taxonomy's terms, and propose a new draft (up to 3 a run) or a change to an item (up to 5 a run). Every tool works as the person the run is for, with exactly their rights. Before each round Teme checks the budget, the hourly limit and that AI is still allowed; a run stops at its round limit (1 to 20, 8 by default), after 600 seconds, or when the budget runs out, and says which (#976).
- **Settings › AI for runs.** Under Models, **Runs with tools** chooses the model runs use, with its own fallback; only models that can use tools are offered. **Tools the assistant may use** switches each tool on or off, and **Most rounds in one run** sets a run's limit (#976).
- **Proposals.** What a run proposes waits 7 days in a **Proposals** block that Teme draws beside the plugin's page (`"proposals": true`) or as an area block of type `proposals`. Each change shows what it would do beside what the item holds now, paragraph by paragraph. **Use** saves a change as a new revision or makes the draft, **Discard** puts it aside; Discard, and Use on a change, can be undone. A change to the text keeps the paragraphs it doesn't touch, with their formatting. A proposal says so when the item was saved since or the person may no longer make the change, and a used one links to the item's history (#976, #1079, #1080, #1081, #1085, #1086, #1087).
- **Runs in Tools › AI activity.** A run is one row with its rounds and tools, a filter shows runs with tools only, and the details list every tool call, the round limit the run had and how it stopped, with a link to each item it changed. Calls are kept as figures only, never what was asked or answered (#976, #1083, #1084).
- **Privacy.** Proposals are included in a person's export, and erasing a person's data deletes them (#976, #1082).

### Database

- `ai_activity`: new columns `rounds`, `stop` and `max_rounds`.
- New table `ai_tool_calls`: each tool call of a run, as figures.
- New table `ai_proposals`: what a run proposed, waiting for the person, with `undone_at` for a change that was undone.
- No existing data changes.

## [1.23.2] — 2026-12-10

A fix for the PHP workers the image starts. The contracts stay at 1.23.0.

### Fixed

- **PHP workers follow the container's memory.** In 1.23.1 the image was meant to work out web's PHP workers from its memory limit, but the base image's own setting of 20 counted as a value you had set, so every install started 20 workers whatever its memory. The image now sizes them from the limit (6 in 1 GB) and says so in its log; with no memory limit it starts 20, and a value you set for `PHP_FPM_PM_MAX_CHILDREN` still wins. An empty value counts as not set (#1073).

## [1.23.1] — 2026-12-10

Fixes for running Teme: the version it reports, the PHP workers it starts, and a confirmation for plugin buttons. The contracts stay at 1.23.0.

### Changed

- **PHP and queue workers follow the container's memory.** When `PHP_FPM_PM_MAX_CHILDREN` isn't set, the image works out how many PHP workers fit in the container's memory limit (6 in 1 GB, from 2 to 32) and says so in its log; when `TEME_QUEUE_WORKERS` isn't set, it starts as many queue workers as fit (1 to 8). A value you set still wins. The Docker Compose recipe gives `web` a 1 GB limit and no longer pins 10 PHP workers, and `teme:doctor` warns when a worker count you set can't fit in the memory limit (#1054).

### Fixed

- **The version on a site run from a checkout.** When `TEME_VERSION` isn't set, Teme reads the version from the release tag the checkout is on, so Tools › Updates and the update notices know which release is running. Images are unchanged (#1058).
- **Plugin buttons that ask first.** A plugin's settings and area buttons that declare a confirmation now ask before they run, as row actions already did, and the server refuses them without it (#1059).
- **The guides' screenshots are retaken again** at each release (#1060), four browser tests no longer fail on a slow machine (#964, #923, #1044), and a test worker no longer crashes on a shared test plugin (#1066).

## [1.23.0] — 2026-12-10

Connected accounts, uninstalling from the admin, a live preview for theme settings, ready-made theme blocks, and views and visitors from a figures source. The contracts are at 1.23.0.

### Added

- **Connected accounts.** Settings › Connected accounts lists every account on another service that plugins post to or send through, with which plugins use each one. Connect signs in to the service and comes back; Teme keeps the keys and never shows them, and a plugin never sees them either: it asks Teme to send for it (`contributes.accounts`, `ConnectedAccounts`). Mastodon is built in and registers Teme on each server by itself; a plugin can declare other services (`contributes.accountProviders`). Keys are renewed before they run out, and an account that needs signing in again says so (#455).
- **Uninstall a plugin from the admin.** A disabled plugin's menu offers Uninstall…, which lists everything the plugin brought and what stays, refuses while anything still uses it (naming each, with a link), and asks for the password before removing it all (#990).
- **Theme settings beside a live preview.** The active theme's settings sit beside the live site, with a page chooser and phone, tablet and desktop widths. Changes show as you make them, and nothing reaches visitors until you save (#757).
- **Theme blocks.** Five ready-made, accessible blocks for themes: a menu toggle, a search box with suggestions, a light, dark or system switch, "load more" for lists, and share. Each works without JavaScript, and core keeps its script while a theme can restyle the markup (#822).
- **Views and visitors.** A plugin can supply figures (`HasFigures`), chosen on Plugins › Provider choices as "Figures (views and visitors)". Teme shows them in a Views column in the content lists, a Views line in the editor, and a "This week" panel on Home, saying how fresh they are; with no source, nothing is collected. Sites choose which sorts readers may use on lists (Newest, Most read, A to Z), and themes draw them (`$listing->sorts`). A figures plugin can switch on a cookie-free counting signal from public pages (#609).

### Theme view data

- `$listing`: gains `sorts`, the sorts readers may choose on this list (empty when the site offers only one). Existing keys are unchanged.

### Database

- New tables: `connected_accounts`, `account_app_keys` and `account_app_registrations` for connected accounts; `item_figures` and `figures_sources`, a cache of a figures source's numbers. No existing data changes.

## [1.22.0] — 2026-12-09

The gaps plugins and themes still hit. The contracts are at 1.22.0.

### Added

- **Security headers from plugins.** A plugin can add security headers to every public page (`contributes.pageHeaders`: frame options, nosniff, referrer policy, permissions policy, cross-origin policies), from a setting the administrator chooses. When two plugins ask for one header the stricter value wins, and a plugin can never weaken what core sends. While such headers are on, pages are served by Teme from the page cache rather than as plain files, and Tools › Status says why (#1035).
- **Consent before tracking scripts.** A plugin marks each script with a kind (statistics, marketing, preferences). While a consent plugin is enabled, core holds those scripts until the reader agrees to that kind; the banner itself comes from the consent plugin. Code added in Settings › Site code, such as an ad network's own consent manager, is never held and loads before plugin scripts (#143).
- **Sign-in events.** Plugins can hear when someone signs in, fails to sign in and signs out, with nothing sensitive passed on (#1036).
- **More from the access gate.** A rule set can watch without refusing, signed-in people pass by default with a tamper-proof marker, and a plugin can read its own security-log lines and what its rules did (#1037).
- **People's pictures.** Themes get each author's picture, and Settings › People chooses the default for people without one: initials, or Gravatar fetched and served by the site itself, so readers' browsers never contact Gravatar (#198).
- **More for themes to read.** The site's feed address, tags on list items, the social network behind a menu link (`network` on each `$navigation` item), a category or tag setting type, and recent stories on the not-found page (#1038).
- **Demo content and a starter theme.** `teme:demo:seed` fills a development site with realistic people, posts, pages, comments, menus and the theme's regions; a theme can ship its own demo settings. A blank starter theme and `teme:theme:new` start a new theme (#378, #823).
- **For plugin and theme builders.** The testing kit can agree to a plugin's hosts and drive its areas, panels and status checks; themes' tests can change settings, fill regions and make menus. A plugin's scripts and stylesheets can serve a named group of its insertions (#682, #683, #893).
- **Uninstall a plugin in one step.** `teme:plugins:uninstall` lists everything a plugin brought, refuses while anything still uses it, and removes it all (#990, console only for now).

### Theme view data

- `$navigation`: each item gains `network`, the social network its link points to (`mastodon`, `bluesky`, `x` and others) or null, so a theme can draw the right icon. Existing keys are unchanged.

### Database

- One added column, `consent` on `plugin_scripts` (default `necessary`). No existing data changes.

## [1.21.0] — 2026-12-09

Plugin surfaces: plugin cards in articles, a plugin's own admin page, imported plugin blocks kept and taken over, and a plugin's records to and from a file. The contracts are at 1.21.0.

### Added

- **Plugin cards in articles.** A plugin card can declare where it may go (`places`: regions, articles or both). Editors find plugin cards in the block picker's "From plugins" group, each marked with its plugin, and set them up in the right-hand panel as they do core's cards. A card whose plugin is switched off stays in the article, greyed, with Open Plugins and Remove the block; readers see nothing, unless the card declares a plain stand-in (`fallback`), such as a quote shown as a plain quote (#471).
- **Imported plugin blocks are kept.** A WordPress block or shortcode no Teme plugin draws, but which carries settings, now comes across as a placeholder card that keeps its name, its settings and the original text; readers see nothing in its place. Old-site addresses in its settings become links to the right item, or are reported. The import report lists every kind kept (#970).
- **Plugins take imported blocks over.** A plugin declares the WordPress blocks and shortcodes it can convert (`contributes.importedBlocks`, `ConvertsImportedBlocks`). If it's on during an import, they convert as articles arrive. If it's installed later, **Convert all with <plugin>**, in the import report and on the Plugins page, converts every placeholder across the site in the background, keeping each article's earlier version in History; **Convert with <plugin>** on a single card does the same for one, with Undo. The plugin guide tells authors to add this when their WordPress plugin puts shortcodes or blocks in posts (#970).
- **A plugin's own admin page.** A plugin can draw its own page in the admin with Teme's own components: the admin shares one copy of React and its component kit, which a plugin imports by name and never bundles (`contributes.pages`, `"adminApi": 1`, `HasPluginPages`). Core serves the plugin's built files from its package, keeps a failing page to a one-line notice, and places the page in the menu. A Vite preset, the kit's types and a starter plugin are in the contracts package and the handbook. The plugin's own editor pane, field input and full-screen workspace follow (#1028). Refs #821.
- **A plugin's records to and from a file.** Beside its settings, a plugin's own records (redirects, forms and the like) can be exported and imported, with the same preview of what's new, changed and unchanged, secrets left out, and items matched by their address on another site (`TransfersRecords`) (#966).

### Database

- One added table, `imported_block_conversions`, for the runs of Convert all. No existing data changes.

## [1.20.1] — 2026-12-09

Moving large sites. What a 24,500-picture, 14,700-post import taught. The contracts stay at 1.20.0.

### Changed

- **Picture copies are made when first needed.** A resized copy of an image is made the first time a page asks for it, then kept as a file the web server serves. Uploads no longer queue every size, and an import queues none, so a large import no longer leaves tens of thousands of conversions waiting. Originals are never changed (#1012).
- **"Copies in"** on Settings › Media chooses WebP (the default) or the original's format, and AVIF where the server can make it. **Regenerate copies** on the same page remakes existing copies, with progress, Stop and Carry on, and `teme:media:regenerate` runs it from the console (#1012).
- **The media library never shows "Preparing…".** Every tile shows its thumbnail, made on first view, or the file type's icon (#17).
- **Lists number every page.** The pager numbers pages up to the last, with first, last, the pages beside the current one and gaps; a **Go to** box takes you to any page; and "1 to 20 of 14,717" shows on the left. Unfiltered posts and comments show their exact total, and a filtered list counts to "100,000+" (#1000).
- **Tools › Updates, rebuilt.** The update's card, a step bar from backup to health checks, the notes of every release the update brings, the work still running, the site and its deploy history, and how to update by hand. A banner says when an update can't run, such as without a Dokploy API key, and links the setting (#1002).
- **The Updates page survives the restart.** While the site restarts mid-update, the page says so, reconnects by itself and carries on from the step it reached, instead of freezing (#535).
- **The import page is a timeline.** Four cards (imported, with warnings, failed, time left), then every run with each step and how long it took. The running step shows its count, what's left, the time left and how many posts still show pictures from the old site. One report covers the whole import, with a download per run, a whole-import download and a needs-attention download (#988, #991).

### Added

- **Update notices.** People who can update see a notice on Home when a release is out, which they can hide until the next one; a security release can't be hidden. The bell gets one entry per release, and Tools › Updates shows a count in the menu. Account › Notifications can turn the entry off or add email (#1002).
- **A file's address.** The media details panel shows the file's public address with a Copy button (#1007).
- **Visitors' addresses behind a proxy.** When a proxy Teme doesn't trust hides visitors' addresses, Tools › Status and the first-run page say which line to add (`TRUSTED_PROXIES=private,cloudflare`). An import whose comments nearly all carry one private address says WordPress kept the proxy's address, not the visitors' (#994).

### Database

- Two migrations, both adding: the `media_regenerations` table, and a `phase_log` column on `import_runs` (empty by default). No existing data changes.

## [1.20.0] — 2026-12-08

Sockets plugins asked for while being built. The contracts are at 1.20.0.

### Added

- **Plugins ask each other to act.** A plugin can offer named actions (`contributes.pluginActions`) and another can ask for them, declared under `asks` and agreed to when it's enabled. The answer comes at once: accepted, or refused with a reason. For example, a scheduler asks a social plugin to share a post (#687).
- **Plugins hear each other.** With consent, a plugin can listen to every other plugin's declared notifications (`PluginHookEvent`), so a webhook plugin can pass on what a social plugin announces (#468).
- **Secret fields in plugin areas.** A plugin's record form can hold a write-only secret: it shows "Set · Replace · Generate · Remove" and never the value. Core keeps it encrypted, and the plugin reads it when it needs it (#464).
- **A plugin's settings to and from a file.** Export settings and Import settings sit in the plugin settings page's actions, or wherever the plugin places them. An import shows what's new, changed and unchanged before it's applied, and secrets never travel in a file (#966, settings only).
- **Import fit for real plugin data.** A plugin's WordPress importer can report its options, find the person the run acts for, map terms, and write repeater and secret settings. A refused write now says which key and why (#463).
- **Media sources in the picker.** A plugin can add a tab to the media picker, for example a free image library. Search it, see thumbnails (fetched by Teme from the plugin's agreed hosts), and "Use this picture" brings it into the library with its caption, credit and licence (#116).
- **Caption, credit and licence** when a plugin brings in a picture (#1004).
- **Editorial stages.** A plugin can add stages for drafts, such as Pitch, Assigned or Later. The row's pill shows the stage, Drafts gains a stage filter with counts, and the editor's status pill offers "Move to stage". Publishing or scheduling clears the stage. A stage from a plugin that's switched off is kept and shown as "(plugin off)" (#972).
- **Plugin settings on core cards.** A plugin can add a setting to images, galleries, videos and embeds, such as "Don't offer for pinning". It's shown in the card's settings and written on the page as a data attribute (#472).
- **More schedules** for plugins' background tasks: every 2, 3, 6 or 12 hours (#859).
- **Comment-form fields from a plugin.** Up to two visible fields, a checkbox or a text box, drawn in the theme's comment form, plus a short message to the reader when a comment is held (#1006).
- **A hint under a plugin's item picker** in editor panels (#845).

### Database

- One added column, `stage` on `contents`. It's null except on drafts, and the migration changes no existing data.

## [1.19.6] — 2026-12-08

### Changed

- **Lists show the time beside each date,** in the site's time zone: "18 Nov 2026" then "4:15 pm · Scheduled". This applies to posts, pages and every content type (#992).
- **Columns stays at the right end of the filter row** on a wide screen instead of dropping onto its own line (#1001).
- **The import page shows the pictures run while it runs.** After an import that brought the articles first, the page says Running, with the files brought and the posts still showing pictures from the old site, until the pictures are done (#996).

### Fixed

- **Field labels can be selected and copied** (#983).
- **A long commenter website wraps** instead of widening the Comments table and hiding its other columns (#993).
- **The import no longer counts addresses of things it left out on purpose as failures.** For example, an editorial plugin's status terms (`/?taxonomy=post_status&term=draft`) no longer block "Ready to switch". Addresses that answer "not found" and need a redirect are still listed (#997).

## [1.19.5] — 2026-12-08

### Fixed

- **Captions keep their links, bold and italic.** A caption on an image, gallery, video, audio, embed or code card can now hold links, bold and italic words, on one line, stored like the body: a link to an article on this site is kept by the article, so it follows it if its address changes. Photo credits such as "Photo by … on Pixabay" now come across from WordPress with their links, where before only their words did. Existing plain captions are unchanged. In the editor, a caption's Bold, Italic and Link buttons show while you're writing it. Image captions and credits now appear on the Markdown copy of a page too (#986).

## [1.19.4] — 2026-12-08

### Changed

- **An update asked for from the admin sends two emails, not three:** that it was requested, then how it ended. The "has begun" email is still sent for any update the admin didn't record, the case it is there to catch. A request recorded from the admin now carries the site key's signature, so a row written into the database by hand can't skip that email (#981).

### Fixed

- **The import plan names posts in other statuses correctly.** A site connected with Teme Companion 0.4.0 no longer sees "update Teme Companion" when its site report was made by an older companion (#982).

## [1.19.3] — 2026-12-08

### Fixed

- **Lists nested up to nine levels deep now save.** Before, a deeply nested list could be refused as too deep, though other content keeps its own limit (#45).
- **Readers waiting for a page the cache won't keep get it at once.** When several readers ask for the same new page and it turns out the cache can't keep it, the others no longer wait five seconds first. Waiting still asks nothing of the database, and the older copies the cache serves meanwhile are kept (#23).
- **`php artisan teme:themes:link` on Windows** recognises a theme's existing link and replaces only the link, instead of reporting it as a real folder (#18).

## [1.19.2] — 2026-12-08

### Changed

- **The import names the plugin data it leaves behind.** The plan's list of what isn't imported ends with:
  - one line per plugin, such as "Probably Rank Math data on posts: 12,400 settings. Rank Math is no longer active.";
  - one line for settings no plugin matched;
  - a count of the database tables no plugin matched.

  The finished import's report shows the same lines. An export file counts settings on posts only. Only counts are shown, never values (#968).

### Fixed

- **Posts in other statuses come across as drafts.** This covers posts and pages in a status an editorial plugin adds, such as *Pitch* or *Assigned*. Their words, author, terms and dates are kept, and Teme never publishes them for you. The plan names the statuses by their labels and says how many posts are in them. The report says how many came across in each status.

  A live site needs [Teme Companion 0.4.0](https://github.com/temecms/teme-companion/releases) or later for these posts. With an older companion, the plan says they stay on the old site and links to the companion's download page (#967).

## [1.19.1] — 2026-12-07

### Changed

- **Retry all failed** on Tools › Jobs retries every failed job, not only the first hundred, in the background a batch at a time, so the page answers at once however many failed: "Retrying N failed jobs in the background." (#161)
- **Admin messages say what actually happens:**
  - changing a published address says the old one sends readers to the new one;
  - Compare says Restore brings back an old version;
  - the Media trash says how many days files wait before they are deleted;
  - Backups says a test restore reads up to 50 media files;
  - the AI settings say a fallback model's service may be another company's;
  - the Fields page reads "1 movie", wraps its handle list between words and describes an unreadable field in plain words (#160, #152, #177).

### Fixed

- **Markdown copies:**
  - a page's Markdown copy is linked from its head;
  - `/a-post/.md`, as people type it after an address that ends in a slash, now moves to `/a-post.md` instead of answering 403. It only ever moves to a page on the same site (#953).
- **Comments search:** searching Comments for a rare word is much faster on sites with many comments (#941).
- **Yes or no fields:** a ticked one prints "Yes" in the item's own language (#138).
- **Picture sizes** are written whole before they are served, so two workers never serve a half-written one (#814).
- **The Jobs menu** no longer says "Finished · Finished." (#637).
- **Lazy loading:** a relation loaded lazily is logged on a site that isn't in production, and fails Teme's own tests, so a query per row is caught early (#940).
- **The release step** stamps "since next" written in plain text too, so released files carry the version that shipped them (#925).

## [1.19.0] — 2026-12-06

### Added

- **Search by meaning (Meaning):** Teme can learn what each article that anyone can read is about, so plugins can find articles that are close in meaning. Switch it on in the new Meaning section of Settings › AI: it shows what the first run would cost with the chosen model, then learns the articles in the background, with progress and Pause, and keeps each one up to date as it is published. Only articles that anyone can read are sent to your AI provider: never drafts, private or password-protected articles, nor a published article dated in the future until its date arrives. Making an article private, or moving its date into the future, removes what was learned about it at once. The numbers are kept in your own database. If the provider can't be reached, the run stops, says why and offers Try again. When it is on, an "If you turn it off" box lets you keep what was learned or remove it, with the space freed and the cost of learning again (#948).
- **pgvector, optional:** the numbers are kept with PostgreSQL's pgvector extension. Without it Teme runs as before, and the Meaning section says it can't start yet. The recipe's database image now carries pgvector and installs it on new sites. **An existing site** installs it once, as the database's superuser, in the site's database and its spare test-restore database: `docker compose exec postgres psql --username postgres --dbname teme --command 'CREATE EXTENSION IF NOT EXISTS vector;'` (and the same with `--dbname teme_verify`), from the recipe's `docker` folder, then runs `docker compose exec web php artisan teme:embeddings:prepare`. The operators' database guide gives the details. Backups keep the numbers and bring their indexes back, and the doctor says whether pgvector is there (#948).
- **Voyage AI and Cohere** join Settings › AI as services used for Meaning only, each with its key, Check key and its current embedding models. Embeddings use exactly the model chosen, never a fallback, tell the service whether the texts are articles or a search's words, count against the monthly budget, and are recorded without their texts. A batch the service stops part way is never paid for twice. Cohere's pricing page no longer lists Embed 4, so its requests record their tokens with no cost (#948).
- **For plugins:** the `meaning.read` capability gives `SiteMeaning`, the published items nearest in meaning to an item or a text, and `SiteEmbeddings` turns texts into vectors for a declared task that needs embeddings. A request leaves out at most 500 items (#948).

## [1.18.0] — 2026-12-06

### Added

- **A worker-safety standard for plugins and themes:** a request must leave nothing in PHP's memory that the next one could see. The developer handbook's new Worker safety page gives the rules, and says what Teme's scan can and can't see. A plugin may declare `"workerSafe": true` in its manifest; enabling it is refused, naming the file and line, while its own code, or a trait its class uses, keeps static or global state, changes a property of its class after the constructor, or changes Laravel's or PHP's shared settings. A theme's views are read for the same rules when it is activated, without being compiled, and what is found never stops a theme. Plugins get a `RequestMemo` door for values that last one request or job. Teme SEO declares itself safe. Nothing changes in how sites run, and nothing new shows on screen (#946).
- **`assertWorkerSafe()` in the testing kit:** plugin authors can check their plugin is safe for long-lived workers. It reads the plugin's own code with the same scan as enabling, then runs their addresses many times through one running site, and fails when a request leaves something behind for the next: one person's data shown to another, a changed plugin property or static, a change to Laravel's shared configuration, bindings or event listeners, or growing memory (#946).

### Changed

- **The page cache** no longer stores a page whose render saw a person signed in on any guard, or a person Teme was keeping for the request, even when the request carried no sign-in marker (#946).

## [1.17.2] — 2026-12-06

### Security

- **Links of the form `/index.php/%5Cexample.com` could redirect a visitor to another website.** Teme's web server settings copied a rule from the base image that had this fault (serversideup/php advisory GHSA-3634-2fr7-xpw4). Teme now redirects `/index.php/…` only to a page on the same site, and only for GET and HEAD. The image also moves to serversideup/php v5.2.4. The fix takes effect when the web container is created afresh, as every update does.

## [1.17.1] — 2026-12-05

### Fixed

- **Deleting a person whose items are in the trash** now works with a reassignment, and their trashed items move to the new author (#24).
- **Image sizes** no longer lower a higher PHP memory limit while they are made (#77).
- **Publishing a very long document** no longer fails because of search; its search text is trimmed to fit (#134).
- **The default theme's front page** honours "Show author and date on cards" (#87).
- **The addresses settings link** points to a real screen (#150), and clearing the page cache no longer sends empty database deletes (#132).
- **Types files:** importing one that swaps two fields' handles no longer fails with a database error (#26), and importing the same file again with a Choice field's settings in another order reports no change and keeps the page cache (#175).
- **Deleting a content type** also removes its archive page's addresses and setting, so a type made again with the same key starts from the default address (#172).
- **A field's error** now shows under that field when saving or autosaving in the editor (#55).
- **On a phone,** one tap on an editor toolbar button applies it instead of only closing the keyboard (#54), and the editor's Tools menu fits the screen (#441).
- **Focus rings:** checkboxes, radio buttons, switches and tabs show one when reached with the keyboard (#546).
- **Quick edit** shows the name of an author who is suspended or can no longer write, and keeps them when you save (#67).

## [1.17.0] — 2026-12-05

### Added

- **Plugin tools on the management API:** a plugin can offer tools that a management API key can run, such as one that adds a redirect. A tool that changes things shows what it would change first, and runs only with the token that preview gave, within ten minutes, for the same key, person, tool and input. A preview may read but writes nothing through Teme, and a tool declared to only read can't write either. Each tool names the permission a person needs, shown in words in the consent dialog, and only administrators can run one that names none. A key runs plugin tools only when "Run plugin tools" is ticked for it under Settings › Management API, and every run and refusal is written to the security log without what was sent (#785).
- **A site logo:** the Site icon section under Themes › Theme settings is now Logo and icon, with a Logo picker that takes a PNG, JPEG or WebP picture. Themes read it as `$site->logo` and declare the `logo` image context to draw it; a theme that shows only the site title says so there. The default theme shows the logo in its header, linked home and kept small on a phone, with an option to show the site's name beside it. Changing the logo refreshes every cached page, the media library warns before it is trashed, and the structured data's Organization uses it when the publisher has no logo of its own. A WordPress import brings the logo, the icon and the SEO plugin's default social image (#22).

### Changed

- **Browser tabs name the site:** every admin page reads "{page} - {site title}", and a screen about one thing names it with its kind, such as "Edit: {title}". The pages before sign-in and the error and maintenance pages name the site too. Public pages, and a search engine plugin's own titles, are unchanged (#167).

## [1.16.0] — 2026-12-05

### Added

- **A plugin can change a draft before it is saved:** through the new `BeforeSaveChange` hook, a plugin can change a draft's title or fields when it is created or saved, and when someone presses Save draft. It is never asked while they type, on the timed checkpoint or on a restore. Teme checks the changed values as it checks any save, the editor shows what was stored, and the notice says which plugin changed what, each sentence on its own line. A plugin's refusal can now name a field with `FieldVeto`, and is shown beside that field (#781).
- **Sitemap choices:** a plugin can leave parts of the sitemap out, or turn it off (its address then answers "not found" and robots.txt drops its Sitemap line), but never list a part Teme hides from search. A plugin setting can be a list of switches whose choices the plugin gives each time its settings page opens. Teme SEO uses both in a new Sitemap section, and now needs Teme 1.16. The `sitemaps` permission now reads "Add its own sitemaps to your site's sitemap, and choose which parts it lists, or turn it off." (#585).
- **Image links:** an image card can link to something on your site (stored by its ID, so it follows the item's address) or to a web address, from the same link box as words. A "Sponsored or affiliate link" tick tells search engines the link was paid for (`rel="sponsored nofollow"`), and a chip on the image shows where it links. Pages and feeds wrap the image in its link, and imports keep image links instead of dropping them (#12).

### Changed

- **Plugin assets in lazy regions:** a plugin card in a region that waits for a viewport width now gets its stylesheet and script when the region loads, each added once, and the page no longer loads the script of a card drawn only there. A plugin that writes `<script src>` straight into its pages without declaring it shows an amber warning on its row in Plugins and in its consent dialog; it stays enabled (#783).
- **The publish notice** shows each sentence on its own line, as the save notice does.

## [1.15.2] — 2026-12-05

### Fixed

- **A bubble under a link:** clicking into a link opens a small bubble right under it, saying where the link goes (the item's title and kind, or the outside address), with Edit, Remove and Open. Edit changes the target in the same place, and Open takes an internal link to the item's public page. Ctrl+K opens the link form at the selection, or writes the chosen link at the caret when nothing is selected; Ctrl+Shift+K removes the link; Esc closes the bubble from any of its buttons and returns to the text. Internal links still store only the target's id (#9).
- **The notice after Publish:** the editor says "Published." or "Updated." in a toast, with a link to view the item that says it opens in a new tab, and the side panel no longer jumps when it lands. The missing-alt-text warning stays in the Checks list, where Show scrolls to the image (#14).
- **Tags:** a comma adds the tag typed so far, and a pasted list such as "a, b, c" adds each tag (#13).
- **Compare versions:** changed words are marked more clearly, in light, dark and high contrast (#11).
- **Pasted pictures:** a picture pasted from the clipboard that can't be taken in is reported instead of dropped without a word (#8).

## [1.15.1] — 2026-12-05

### Fixed

- **Work an update cuts off runs again, once:** emails, AI requests, page warmings, emptying comments, plugins' fediverse handlers and plugin jobs that declare one try are taken up again on the new release instead of being recorded as failed. Nobody is emailed twice. An AI answer that came back before the cut is kept, so the editor shows it without asking the model or charging the AI budget twice; if it couldn't be kept, the model is asked once more and the budget counts both calls. A plugin's own job may do its work again, and the plugin guide asks plugins to make that safe. A job that really fails still fails once. Jobs queued before 1.15.1 keep their single try, so the update that installs 1.15.1 may still show a cut-off one as failed (#910, #911).
- **Address rebuilds:** a rebuild the queue hands out again no longer runs a second time, two rebuilds that overlap both run to the end, and Settings › Addresses no longer counts past 100% (#912).
- **The Stackstead guide** now says Stackstead can set a user for each part, so the in-container installer commands are only for hosts that can't. It also explains the updater part, whose deploy token is pasted in Settings › Updates and never written into a compose file (#920).

## [1.15.0] — 2026-12-05

### Added

- **A period menu for plugin statistics:**
  - the period is one button beside the page title, opening a menu grouped into days, months and the year, and longer periods;
  - "All time" is offered when the plugin says when its data begins, and a custom range runs up to two years;
  - keys choose a period (T, Y, W, M, Q, L, A, R) and C switches Compare;
  - charts follow the period's length, by hour, day, week or month (#891).
- **"Compare with before":** a switch in the period menu that each person keeps. When it is off, figures and charts show no comparison, on the plugin's own pages and on its panels on Home (#891).
- **A record's own statistics:** a plugin's record can show its own figures and chart on a Statistics tab beside its form. They are read only when that tab opens, and what was typed in the form is kept while switching (#892).
- **For plugin authors:** `AreaPeriod` gains the new periods, its chart unit and whether it compares. Two optional interfaces arrive: `HasAreaEarliest` says when a plugin's data begins, and `HasRecordStatistics` draws a record's own figures and chart (#891, #892).

### Changed

- **Times of day in the admin's language:** times in settings, opening hours, plugin forms and a post's date and time show the admin's language and its own 12- or 24-hour clock, whatever language the browser is set to. Type the digits and the box moves along; Up and Down change a part, and screen readers hear each change. A required time asks to be filled in before saving. Times are still saved as HH:MM (#895).

## [1.14.0] — 2026-12-04

### Added

- **A warning before an update while work is running:** Tools › Updates names each kind of work still running and how many: imports, exports of the site, bulk changes, address and search rebuilds, media jobs, page cache jobs, fediverse deliveries, plugin jobs, AI requests and emails. A line under the Update button points to the warning. The operators' guide says what an update does to that work, and what to do after a cut-off (#796).
- **More article positions for insertions:**
  - before a paragraph counted from the end, or before or after a block such as the nth image;
  - paragraphs can be counted only when they reach a minimum length;
  - plugins can place markup just before or after an article's title, on the article and page templates of the default theme (#458).
- **Featured images in feeds:** each feed item carries its featured image as an RSS enclosure and, in a full-text feed, at the top of the item (#330).
- **Mail in the operators' guide:** the configuration guide has a Mail section that lists every mail setting, with an SMTP example and how to check that mail works (#647).

### Changed

- **Feed settings live under Reading:** they moved from Settings › Search and social to Settings › Reading, and the values a site saved stay. Where they moved, stored feeds are cleared once so they rebuild with the images (#444).

## [1.13.0] — 2026-12-04

### Added

- **Updates on Stackstead:**
  - Teme's updater can now update a site hosted on Stackstead, through the new `teme/updater-stackstead` driver built into the image. It needs a Stackstead that lets deploy tokens read their own deployments.
  - Set `TEME_UPDATER_PLATFORM=stackstead` and `TEME_STACKSTEAD_URL` on the updater part, then paste a Stackstead deploy token in Settings › Updates, or set `TEME_STACKSTEAD_TOKEN` or `TEME_STACKSTEAD_TOKEN_FILE` on the server.
  - An update deploys the release's tag and follows that deployment. Switching back deploys the old tag, and each refusal is explained from Stackstead's error code (#879).
- **Leave any kind on the old site when importing:**
  - on Choose, any kind can be left on the old site, and leaving one behind is never counted as a problem: the report lists it apart, and a run can still be ready to switch;
  - featured images keep showing from the old site when media stay there;
  - an export file's plan asks who owns items once people are left behind;
  - the Posts and Pages lines say their old addresses answer "not found" after the switch (#656).
- **Large export files:** `teme:import:file` streams an export of any size from any folder outside the application's own files (#901).
- **Person fields in plugin area forms:**
  - a plugin's area form can declare a person field, single or multiple, as settings do. It offers only people who may write content and keeps several choices in the order picked;
  - a choice the record already holds keeps saving even if that person has since stopped writing, and an account that is gone opens as nobody chosen;
  - a person field inside a repeater is refused when the plugin is checked (#894).

### Changed

- **Each taxonomy has its own section in the editor:**
  - the side panel's single "Categories and tags" section becomes one section per taxonomy: Categories, Tags and any taxonomy a plugin or the site adds. Each is titled with its plural name and a count of what is chosen, starts open and folds on its own;
  - the primary category choice stays inside Categories;
  - the box for adding a category has no Cancel button: close it with ✕ or Esc, and focus returns to "+ Add". Esc on its Parent list closes only the list (#677).
- **An ad's websites are named by kind:**
  - an ad's box, and a plugin's settings page, name each address in the ad's code that can never be allowed (plain `http://`, or one with a port) instead of dropping it silently;
  - a region's Custom HTML card names the websites it loads from by kind, each joining only its own kind of the page's policy. An older card keeps the hosts it named until someone changes them;
  - approving, refusing or revoking a plugin's script clears the cached pages that show the plugin's cards (#883).
- **The terms slug hint:** a plugin's terms field that stores slugs shows a hint, linked to its picker, that the plugin saves each term's slug. A chip for a slug no term has says so in its remove label (#845).
- **The updater is steadier:** it writes its driver-name heartbeat less often, and switches the site back correctly when a driver refuses after asking the host without having said it began (#837).
- **Releases:** the release step stamps `"$comment": "@since next"` in the contracts schemas and reminds the maintainer to regenerate the references. The settings, cards and export references are checked against the committed files (#619, #390).

## [1.12.0] — 2026-12-04

### Added

- **Plugins and themes come back after a restore:**
  - every backup now holds the list of plugins and themes installed from the admin, with their versions (not their code);
  - after a restore onto a new server, Teme asks for the same packages at the same versions through the usual installer, each only from the source it came from;
  - a package that couldn't come back shows as a failed request on Plugins › Install requests with its reason, and Settings › Status lists it until it's installed again or a newer restore replaces the list;
  - a plugin that was enabled starts again once its code is back, with the permissions it had (#643).
- **A guide to moving a large site:** in the operators' sizing guide, how to make an import faster and what each choice costs the old site and the new server (#813).

### Changed

- **Old attachment pages redirect by the import's own rule:**
  - an imported WordPress site's attachment pages no longer report as errors. The import redirects them to the picture file or to the post it belongs to, one choice for the whole import, and the report gives one line with the count.
  - the default follows the old site's SEO plugin: Yoast to the file, Rank Math to the post, none to the file. This includes attachment pages under a post's own address.
  - the rule answers only when nothing else does, so it never hides a page or a redirect you made.
  - on a site that has already imported, old attachment pages that answered "not found" now redirect (#650).
- **An empty front page is said plainly:** when an imported front page comes across empty, the report says so at the top, in plainer words (#689).
- **Smaller nightly backups:** the database dump is written uncompressed, so restic stores only what changed and compresses it itself. Old backups still restore (#645).

## [1.11.0] — 2026-12-04

### Added

**For site owners**

- **Request gates for security plugins:**
  - **What a gate does:** a security plugin with the new `requests.gate` capability can refuse visitors before Teme does any work for them, by address ranges, countries, browser words, paths or a rate a minute. Refusals are a short, uncached 403, 451 or 429, logged once an hour per address.
  - **What Teme refuses to accept:** rule sets that are too wide, or that would refuse the person publishing them.
  - **What's never refused:** the Plugins, Extensions and Updates pages, the health check, or the server's own connections. `TEME_GATE_ALLOW` lists more; `TEME_GATES=off` turns every gate off.
  - **Rates and countries:** countries come only from Cloudflare's header sent from Cloudflare's addresses. Rates are counted in Valkey or APCu (now in the official image), never the database; without either, rates are off and Settings › Status says so.
  - **Passes:** a plugin's pass page can grant a signed pass past that plugin's rules, and the plugin can void every pass at once (#357, #867, #442).
- **You decide which outside websites an ad loads from:**
  - **Where:** "This ad also loads from" sits under each ad's code. Someone who may change site code allows websites there, with their password; plugins can only suggest them.
  - **Overview:** Settings › Site code lists every allowed website, with who allowed it and Remove.
  - **What's refused:** wide wildcards and shared networks; one exact address on a network may be allowed.
  - **Existing ads:** on updating, the websites in ads already saved are kept allowed, so no ad breaks (#872).
- **Web search for plugins' AI tasks:**
  - **How:** a plugin's AI task can let the AI service search the web, once you agree to it. Settings › AI has a "Web search for" switch per plugin.
  - **What it costs:** each search's fee counts against the AI budgets.
  - **Where you see it:** Tools › AI activity shows how many searches a request ran.
  - **Which services:** Anthropic, OpenAI and OpenRouter models can search (#862).
- **Settings:** several people (in order), a time of day, and a secret key the page generates, shown once and stored encrypted (#858, #861, #868).
- **The Add plugin and Add theme sheets** show their five sources on one row, Directory first, scrolling sideways on a phone. The Upload tab has a drop zone that reads the package and version from the chosen file (#665).
- **The editor's link preview** is headed "How the post will look", and its picture carries its own alt text (#843).

**For plugin authors**

- **Fields of your own on any content type:**
  - up to 24, including dates, email addresses, multiple choices and lists;
  - shown in Search and social or as a closed side-panel section;
  - text fields can be marked as findable by the site's search;
  - your jobs read and write only your own values (#856, #864).
- **Content:**
  - read a published item's body;
  - filter, sort and count the queue;
  - create an item straight into review;
  - name the file you add from an address (#855, #860, #866, #865).
- **Plugin areas:**
  - read one row by id, for row actions past the first 1,000 rows;
  - tables follow the chosen statistics period;
  - Today, Yesterday and Last 12 months periods;
  - a time field;
  - choices from the plugin for a select or multiselect;
  - one script or stylesheet for every insertion;
  - a check before save can warn without refusing (#831, #873, #825, #871, #874, #875).
- **Editor panels:** an action's select can take its choices from the plugin. Its post picker shows the saved item by its title (#842, #845).

### Changed

- **Plugin consent:** the enable dialogs list the places a plugin adds rather than every setting, say where its settings live, and stay within the window (#877).
- **Settings:** writing a secret that has no field on the form no longer makes an open settings form stale (#833).
- **Anthropic** requests cache their instructions, so repeated instructions cost less (#863).
- **Plugin guides:**
  - manifest examples match the schema, and a test keeps them so;
  - public route handlers, `visibleWhen` on yes or no settings, and folder plugins' own `vendor/` are documented as they work (#869, #870, #876, #542).

## [1.10.2] — 2026-12-03

### Security

- **Updated libraries with published security fixes:** Laravel 13.39 to 13.45, the Symfony components 8.1 to 8.2, and the passkeys library (web-auth/webauthn-lib) 5.3.10 to 5.3.17, with their dependencies. The fixes cover, among others, temporary signed links that could outlive their expiry, a way around mass-assignment protection, visitor addresses forged through the Host header on some hosts, unescaped values in some Blade components, and several passkey checks. Every site should update.

### Changed

- **Inertia** is updated to 3.8 on the server and 3.11 in the browser: maintenance releases, with no change to how the admin works.

## [1.10.1] — 2026-12-03

### Fixed

- **Updates and errors in the admin:** when an update or a failure stops the admin from reaching Teme, it shows a calm notice instead of a raw error page, and carries on once Teme answers. A save the site never received is sent once more; a save that may already have gone through is never sent again, and you're asked to check your changes and save again. "Something went wrong, so nothing was saved. Try again." appears only when nothing can have been saved, and "The site didn't answer, so this may not have saved. Check it, then try again." when Teme can't know. What you typed is kept (#432).
- **Draft titles stay private until published:** plugins, hooks, the public fediverse object and comment emails now name a published item by its published title, even after a draft with a new title is saved over it (#847, #885).
- **List screens:** scrolling up and down with the pointer over a wide table moves the page again (#434), and a wide table can be reached with Tab and scrolled with the arrow keys, with a visible focus ring (#435).

## [1.10.0] — 2026-12-03

### Added

- **Updater drivers for any host:** Teme's updater now reaches your host through a driver, chosen with `TEME_UPDATER_PLATFORM`. A driver for another host can be added without changing Teme's updater. Drivers come with Teme's official image (#853).
- **For driver authors:** one published interface in `teme/contracts`, `UpdaterPlatform`, plus three optional ones, `HasPartHealth`, `GuardsUpdate` and `HasUpdaterOfItsOwn`. A new guide, *Writing a driver for the updater*, covers them (#853).

### Changed

- **Dokploy's drivers moved into their own package,** `teme/updater-dokploy`, which ships with Teme. Nothing changes for a Dokploy site: the same setting names, the same saved API key, and the same calls to Dokploy (#853).
- **Settings › Updates** shows the chosen driver's settings, including on a Compose site's web part, which learns the driver from the updater. When no installed driver has the name you set, it says so plainly (#853).

## [1.9.1] — 2026-11-29

### Fixed

- **Database passwords stay out of logs.** A connection address pasted into `DB_HOST` (or the test restore's host settings) is caught before Teme connects, with one sentence saying which setting to use instead, and any database password in an error Teme reports, logs or stores as a failed job is replaced with `***` (#238).
- **Imports:** after the password confirmation, Carry on and catch-up go on without a second press (#809), and the address check shows how far it has come, within its phase (#812).
- **Plugins:** `ContentReader::published()` gives a published item its published title, never the title of a draft saved over it (#819), and a job that fails for good no longer offers a retry in the person's inbox (#834).
- **The admin on a phone:** choosing a page closes the menu; expanding a section, ticking Customise menu, or a page refreshing itself leaves it open (#454).
- **Enabling a plugin with content types** shows a short notice in plain names; the full list, grouped by what was added, taken over, changed or no longer in its file, is under What changed on its row (#626).
- **Comments list:** a long title in "In response to" wraps in its cell, and its full text shows on hover (#807).

### Changed

- **Database addresses as URLs:** the weekly test restore's spare database and restore account take a URL (`TEME_VERIFY_DATABASE_URL`, `TEME_RESTORE_DATABASE_URL`), or the site's own `DATABASE_URL`, read setting by setting; the database name is always the connection's own (#838).
- **Hosts that start a site's parts together or can't set a user:** two commands in the image, `teme-installer` (the installer part's entrypoint, dropping to the installer's own user) and `teme-installer-check` (runs the installer's check as a release step) (#804, #841).
- **Logs:** the image writes each line as JSON, with its level and stack trace; `LOG_STDERR_FORMATTER=default` gives plain lines again (#840).
- **Health check:** `/up` answers a request addressed to the container's own IP address, for hosts that check a part that way; every other page still answers only the site's address (#839).

## [1.9.0] — 2026-11-29

### Added

**For site owners**

- **Pictures from a copy of the uploads folder:** an import can take the old site's pictures from a copy of its uploads folder instead of asking the old site for each one. Upload a zip of up to 10 GB on the import's plan, or attach a folder or zip on the server with `teme:import:uploads`. Each run's report says how many pictures came from the copy, how many from the old site, and how many files were left out. The folders of form and shop plugins (WooCommerce uploads and logs, Gravity Forms, WPForms, Ninja Forms) are never brought in. Teme deletes a copy when it is replaced, when you delete it, when its upload is left unfinished for a day, or 30 days after the last import from that site; a folder named on the server is never deleted (#791).
- **Backups by the host:** set `TEME_BACKUPS=host` when your host backs up the database, the volumes and the settings. Teme then runs no backup or weekly test restore of its own, asks for no spare database, and its update screen says the host keeps the restore point. If you also set up Teme's own backup, its weekly test restore uses a temporary database that a separate restore account makes and drops each time (`TEME_RESTORE_DB_USERNAME`). An unknown `TEME_BACKUPS` value stops Teme from starting, with a plain sentence (#815).
- **Import readers read big files:** a file from another system's export is read page by page, so a large one no longer has to fit in one job, and each item keeps its language: Teme adds the languages the site lacks and links the translations (#811, #810).

**For plugin authors**

- **Pickers:** a plugin form can pick posts and pages, searching as you type and listing only what the person may open, and a terms field searches instead of listing the first 500 terms. A terms field can store each term's slug, warns about a slug no term has now, and refuses it at save. A select in an admin area form can take its options from the plugin each time the form opens (`OffersFieldChoices`) (#466).
- **Editor panels** can show rows, a preview card of the post, and the values the plugin saved with it; a panel action can start from those values without losing what the person types (#470).
- **Admin areas:** row-only actions, link cells to outside addresses, a record header with a status pill, a statistics period with charts by day or week, and tab counts. Core refuses an action the plugin marked unavailable for that row (#465, #768).
- **List filters:** up to two filters on the content lists, each a select matched against an indexed text column in the plugin's own table (#802).
- **Terms:** with `terms.write`, a plugin can create, update, list and remove terms of the taxonomies it brings, through `TermWriter` (#628).
- **Downloads:** in a long job, a plugin can download files of the size it declares (16 MB by default, up to 128 MB a file), following redirects only to hosts it was granted, and check a file's headers first. Raising the limit asks again (#361).
- **The security log:** with `security.log`, a plugin can write lines of the kinds it declares, at most 60 an hour, and a person's lines reach their data export (#362).
- **Scripts:** a plugin can ship a built script for each card or page insertion, with `site.scripts`. Teme serves it only for a plugin the site's owner agreed to, links it only on pages that draw its output, adds its declared origins to the page's security policy, and lets a theme switch it off. The Plugins screen and the consent dialog show each plugin's scripts' compressed size, with a warning past 20 KB (#817).
- **Insertions:** a fixed insertion can say the screen width it shows from, so a desktop bar stays off phones (#473); markup can go at the start or end of a theme's region with `regionStart()` and `regionEnd()` (#476); and a job can tell the page cache which pages its insertions or cards changed (#474).
- **The comment check's hidden field:** the chosen comment-check plugin can declare one hidden field in the comment form, as a fixed value, the browser's time, or an off-screen trap, and its value reaches the check (#805).
- **Jobs:** a job can fail for good without a retry (`JobFailed::permanently()`), set its closing line, and read its own permissions. A job a person started tells them when it finishes; schedules and hooks stay quiet on success, and failures always tell someone.
- **Content and people:** a published item's card, its excerpt and featured image with every size, through `ItemCardReader` (#461); a draft's owner (#462); the site's time zone (`SiteInfo::timeZone`); notices to a plugin's whole audience; hooks when a person is invited or joins; and up to 100 secrets a plugin receives while it runs, kept encrypted.

**For theme authors**

- A theme that overrides the region component must print its new `$start` and `$end` parts, where plugins place markup at a region's start and end.

### Changed

- **Plugins whose tests fake core's interfaces:** `SiteInfo`, `Notices` and `JobContext` have new methods, so a test double that implements one of them needs those methods too. Plugins that only call them need no change.
- A plugin enabled with `people.read` before 1.9.0 keeps running, but gets owner names and the invite and join hooks only after an administrator agrees again from the Plugins screen.
- The cleaner for plugin markup also leaves out `<base>` and `<meta http-equiv>`, and checks an `<object>`'s address as it does a link's.

## [1.8.1] — 2026-11-28

### Security

- **Plugin markup on public pages could run script.** Teme cleans the markup a plugin inserts into pages and articles, but some markup reads differently to the cleaner and to a browser, and some was never looked at (a template's content). A plugin allowed to insert markup could use this to run script that the cleaner and the site-code approval should have stopped. The cleaner now leaves out the elements that read differently, cleans its own result again until nothing changes, and refuses markup that keeps changing. Plugin markup can no longer carry the `data-teme-` attributes core's own scripts act on (#824). Every site running a plugin that inserts markup should update.

## [1.8.0] — 2026-11-28

### Added

**For site owners**

- **Provider choices** (Plugins › Provider choices): pick which enabled plugin fills the image service, search and comment check, or none. A plugin turned off has its choice cleared, with a notice, and a warning shows while a chosen plugin is missing (#779).
- **The brand colour** is now the site's identity colour, written for themes as `--teme-brand` and used for the browser's theme colour. A theme can use it as its accent; the default theme does unless you switch that off. Your existing colour carries over (#261).
- **A site icon** in Settings › Design: the favicon and home-screen icon, made as PNG in the sizes browsers and phones ask for, with the active theme's icon as the default (#388).
- **Style variations:** a theme with several looks offers them in a Style select (#371).

**For plugin authors**

- **Comment check:** a plugin can judge each comment, and each fediverse reply, before it's saved; the stricter verdict wins. Core's block list still applies after a plugin approves; nobody who looks after an item is asked about; and the cheap refusals (comments off, signed-in only, rate limits, duplicates, the fediverse hourly limit, edits by someone else) happen before a plugin is asked (#360).
- **Search engines:** with the new `search.read` permission, a plugin can answer the site's searches. Its index follows publishes, unpublishes, trashes and deletions; switching engines refreshes cached search pages; every hit is re-checked as public, in the reader's language and of a searched type; snippets are escaped; and core's search stands in when the engine fails or is slow (#780).
- **Check before save:** a plugin listening for `BeforeSave` can refuse a save or a schedule with a reason. A slow or failing check lets the save through. A plugin's own writes and a scheduled publish when it runs aren't asked (#781).
- **Import readers:** a plugin can teach Teme's import to read another system's export file, through the same plan, runs, report and redirects as WordPress's. Tools › Import asks which reader reads an upload; each item keeps its old address, which redirects; a second import changes nothing. People with no login come across as authors; a plugin's registered taxonomies come across. Everything a file can't bring is named on the plan and in the run's report, never dropped silently (#782).
- **Stylesheets:** a plugin can ship a built stylesheet for each card or page insertion. Teme serves it itself, inside a cascade layer below the theme's rules, only on pages that draw that output, and refuses a sheet it can't serve safely. A theme can switch a plugin's stylesheet off (#783).
- **List actions:** row actions on content lists, and bulk actions for the selected items, each queuing the plugin's job as the person who clicked, after a confirm sentence where the plugin sets one (#118).
- **Home panels:** a plugin's panel on Home, under its area's permission, with tables keeping their date and badge formats (#784).

**For theme authors**

- **Fonts:** core writes the `@font-face` rules from the manifest's fonts, with `unicode_range`; leave them out if the theme ships its own (#372).
- **Your own tokens** with `custom_tokens` and `custom_tokens_dark`, beyond core's list (#370), and **style variations** as named sets of tokens, fonts and accent (#371).
- **Overrides of core's components** (region, navigation, languages, image, between-items, comment form), each declared with the contract it was written against. The document shell and the script helpers can't be overridden, and a comment-form override must keep core's fields, which the theme check enforces (#788).
- **More setting types:** number, image, menu, links, url and textarea, with groups drawn as foldable sections. Templates read an image as address and alt, and a menu as navigation items (#373, #685).
- **Headings:** every heading in the body has a stable id, and articles give templates a headings list for contents links (#369).
- **Front-page regions** "Front page top" and "Front page sections", for a static front page (#593).
- **Tables:** core wraps every table in the body so a wide one scrolls sideways, and the default theme styles them (#19).
- **The theme check** reads every view, finds between-items in skin folders, and says when a check couldn't run (#686). The script budget warning is 20 KB compressed, and the guide covers scripts under the page's security policy (#374).
- **The view-data name `plugins`** is reserved for core; themes offer share buttons, contents and the like as their own settings (#20).
- **Default theme on phones:** long words, addresses and code lines no longer widen the page; inline code and rules are styled (#594, #91).

### Not in this release

- The comment form's hidden field for comment checks (issue 805), and erasure of a commenter's data reaching a comment check: the guide asks checks to keep nothing for now.
- Filters on content lists for plugins (issue 802).
- Import readers read a whole file in one job, so a file over 64 MB is refused when its upload starts (issue 811); a per-item language isn't carried yet, so a file in several languages comes across in the site's default language, and the report says so (issue 810). A plugin's taxonomy reaches a post only where its content type has that taxonomy; otherwise the report says the post isn't filed under it.

## [1.7.1] — 2026-11-27

### Fixed

- An animated GIF with many frames no longer runs the server out of memory: an import no longer stops at "Images from other sites", and the same GIF uploads in Media. Only its first frame is read, as before (#806).

## [1.7.0] — 2026-11-26

### Added

**For plugin authors**

- **SEO sockets:** an SEO plugin can set an item's robots value, only ever to make it more private (#483), and set the page title, with the social title and structured data following it and an item's own social title still winning (#776). A plugin's sitemap leaves out items of a type hidden from search (#484). A plugin that answers too slowly for a page's tags, structured data, sitemap, title or image addresses is skipped for the rest of that request, and the fault is recorded once (#482, #765).
- **Image service:** a plugin can give your images' addresses from an outside image service, such as one that resizes on request (#324).
- **More hooks:** a file's details changing, moving to the trash, coming back or being deleted for good (#772); a category or tag created, changed or deleted, and an item's categories or tags changing, told once per item (#773); which cache tags and public addresses each purge touched, for purging an outside cache (#771).
- **Redirects:** a plugin with the new redirects permission adds, lists and removes its own redirects; Tools › Redirects shows which plugin added each one (#778).
- **Sending files:** the outbound door can upload files and send exact signed bytes, up to 10 MB (#478).
- **Console commands:** a plugin can add commands under its own name while it's enabled, and can never replace a command that exists (#614).
- **Export:** a plugin can add its own files to the site export; one that fails is listed as left out and never stops the export (#777).
- **Removing a plugin's data** also removes its saved settings and stored secrets, and the security log says so (#775).

**For theme authors**

- **Addresses:** the posts page's address and every archive's address (#386), and breadcrumbs that run through a type's archive page (#385).
- **Listings:** an exact total (#727), each item's reading time (#728), a page's siblings, previous and next, and `<x-teme::items>` to list a type's items from any template (#384); search pages say which section is chosen and how many results each holds (#725).
- **The body as blocks** (#382), read only when a template asks.
- **Regions and cards:** a card knows the region it is drawn in (#375); `@regionHasContent` says whether a region has anything to draw (#376); a region can be drawn only from a given screen width, and its content isn't loaded below it (#377); core's card styles sit in the `teme.core` layer, so a theme restyles cards with ordinary CSS (#83).
- **Archive pages** have their own heading and opening text, set in Site › Types (#383); **authors** can show a role, coverage and links on their public page (#726).
- **For a theme's script:** search suggestions as the reader types (#752), and any public listing's page as data, for a Load more button (#753).

**For editors**

- A guide to importing from a live WordPress site, including the site's other addresses and bringing the articles first, then the pictures (#751).

### Fixed

- A scheduled region publish whose Custom HTML code changed on the site after it was scheduled no longer publishes that code unattended: it fails with the reason, and the person who scheduled it is told in their inbox (#735).

## [1.6.1] — 2026-11-26

### Fixed

- Running the tests can no longer empty a site's database: the test run stops before it touches a database when Laravel's configuration is cached or the database's name doesn't end in `_test` (#754).
- `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback` and `db:wipe` refuse to run on a site's own database, in every environment, unless `TEME_ALLOW_DATABASE_WIPE` is set for that run (#792).

## [1.6.0] — 2026-11-26

### Changed

Every built admin screen now matches the approved design.

- **The shell and Home:** no site-wide notice strip under the top bar; backups and the page cache show in Home's new Site status panel. Section breadcrumbs on every screen (Site / Themes, Account / Profile, a plugin area and its pages). Tools and Settings open their lists from the menu; Customise is a menu of ticks that apply at once; an initials-only account control; accent counts; the jobs control always shown. Home's header offers + Post, + Page, Upload media and Customise; Home is highlighted only on Home.
- **Themes:** the active theme has its own card, with Theme settings on the theme's own page (sections at the side, regions as chips, Back to themes) and a warning before a switch hides its cards; theme cards name their maker once.
- **Plugins:** the list is a table with large icons; the consent dialog shows what a plugin adds to the admin, what it listens for and needs, and its AI budget and hourly limit; Requires and Required by under each plugin, and a dialog with Show when another plugin needs one you disable.
- **Plugin areas:** Add in the page header; Edit and Duplicate under each name; a pager; failed blocks with Try again; statistics with the earlier period, a legend above and Show as table; a record's page with the area header, All … back and a quiet Delete; worded repeater buttons.
- **Inbox and notifications:** kind icons, Failed marks, Mark as read that stays on the Inbox, and where each item comes from.
- **Content:** dates that fit their column; Author, Categories and Date on the filter row with the rest under More filters; thumbnails on every type's list; borderless menu items with Open in new tab in each item's details; Regions with underline tabs, the active theme named, card actions as drawn and a live slots-used count; the media panel's fields in the design's order; Comments switched off says so.
- **Tools:** an imported site's page has one progress card and Progress, Report and History tabs; the report groups notes under plain names, each with its items; Connect is the main way to add a site. Panel titles, search fields and figure dots as drawn.
- **The editor, Settings and account:** the address is edited in a popover and saved with Save draft or Update, never on its own; each refused address says why in plain words. Search and social says what an empty field will use. Revoking a preview link asks first. Quote on the toolbar; Compare on one line; "Brand colour"; switches and option cards as drawn. A refused page names who may open it; the maintenance page names the update step.

### Fixed

- Account › Notifications shows Backup alerts again to those who manage backups.
- AI activity pages far down the list no longer count every earlier request.

### Fixed

- Editor: a taken address with Save draft is refused before any revision is written, so the autosave stays; a refused Update leaves the live address where it was. Preview and share links never move it.
- Editor: tidying an address keeps combining marks (Hindi, Thai) the way the server does; emptying the field stays pending until Save.
- Compare versions: Before, Restore the before version, and After sit on one line.
- Account: the picture hint names Settings › People for the site’s default.
- Admin 403: names the route’s permission only when that permission refused; a/an matches each role; holders load in one query.

## [1.5.1] — 2026-11-25

### Changed

- Regions: a Custom HTML card has no on/off switch any more. Remove the card to take its code off the site; the region's history brings it back. The update removes the cards that were switched off from their regions (and from any editor's unsaved changes), logging each with its code in the security log; older versions of the region keep them.
- Regions: a Custom HTML card's code box is labelled **Code**, with a hint under it, and the hosts its code loads from are folded under **More: hosts this code loads from**.
- Navigation: a menu's **Show in** places save with **Save**, together with its items, and the page warns before you leave with a place changed.

### Fixed

- Regions: long region names wrap inside the list instead of running under the chosen region.
- Regions: switching between regions is instant for a region you have just looked at.
- Regions: an editor's save is no longer refused over a Custom HTML card's switch; saving a region with two Custom HTML cards that share an id is refused for people who may not manage site code; the page policy worked out for a card is kept for 30 days, not for ever.
- Navigation: the Categories and Tags tab of **Add an item** lists the most used ones as soon as it opens.
- Import: a post edited while its pictures were being brought over no longer counts as waiting once its old-site pictures were replaced or removed.
- Import: an old-site featured image is shown from the old site only when it is on the old site's own addresses.
- Plugins: saving a plugin's settings no longer sends a person to a page they cannot open.

## [1.5.0] — 2026-11-25

### Added

- An import from an export file downloads several media files at once, 4 by default: Settings › Media › Imports › Files fetched at once, from 1 to 8. It goes only as fast as the server's queue workers allow, each taking one file at a time; the Docker image starts more of them with `TEME_QUEUE_WORKERS`. An import already started, or carried on, keeps fetching one at a time. The import from a live site still fetches one at a time.
- Import can bring the articles first and the pictures after: on the plan, Media files offers Bring the articles first, then the pictures, for an export file and a live site alike. The posts arrive quickly, showing the old site's pictures where they stand, and a picture pass then downloads every media file, the ones in use first. As each file arrives, the posts using it switch to the library's copy. A post someone edited here in the meantime is left as it is and listed in the report.
- An Image card and a featured image may show a picture from the old site while an import copies it. The editor says "From the old site, being copied" and offers Replace; only the import writes such a picture.
- The import screen shows the picture pass as its own row under its import, with how many files it brought and how many posts still wait. Bring the pictures again starts another pass for files that could not be fetched.
- Plugins can offer cards for a theme's regions, such as an ad slot or a sign-up form. Editors add them from the region's Add card list, fill in their settings and publish them with the region. A disabled plugin's cards stay in the region, show nothing on the site, and come back when it is enabled again.
- Themes can bring their own cards for their regions, such as an author bio. Editors add them from Add card under the theme's name. A theme's cards show only while that theme is in use; on a switch they are kept with its regions, counted under Regions › Other themes, and Themes says before the switch which cards it hides.
- A plugin with its own area keeps its settings as that area's Settings tab. Settings › From plugins links there as “on its own page”, and the old settings address redirects.

### Changed

- A region's Custom HTML card now holds its own code, such as one ad unit, instead of naming code kept in Settings › Site code. Only administrators paste, see or change it, and saving or publishing a change asks for their password again; editors see the card and may move or remove it. Every change is logged. Editors can't publish an administrator's unpublished change to it, and it is never published on a schedule. On upgrade, code placed with a card moves into the cards that placed it, kept on or off as it was, and Settings › Site code no longer offers “Placed with a card”.
- Content › Regions is one screen: every region of the theme in use, under the groups the theme gives them, with how full each is and a dot for changes not published yet. Choose one to add cards, grouped by where they come from, edit a card's form in place, move cards up and down or drag them, and remove them, then save a draft, publish, or discard the changes. The full editor stays a click away for history and comparing. A theme may now put its regions in groups, such as "Ad placements".
- A theme's region now takes every card unless its theme names the ones it takes, so a plugin's cards fit regions their theme never heard of. The default theme's After the article region takes every card. A theme may also tell its region's cards the space they have, such as 300x600.
- Admin pages are named by the breadcrumb: the large repeated heading is visually hidden, and the page's description sits as one quiet line under the crumb beside its controls.
- A plugin's area may name its own menu icon; the menu marks every plugin entry with a plug, and editor panels and areas share a wider set of Lucide names.
- A plugin's area header shows its picture (or initials) at 32 pixels beside the title, served to whoever may open the area.
- Enabling a plugin says where its parts appear (area, settings, editor panels, Tools), or that it runs in the background.
- A plugin's area page can no longer have the id `settings`, which its Settings tab now uses, as `records` was already taken. A plugin whose area names a page `settings` gives it another id.

### Fixed

- Media: on a phone, a file's details open without the Next button's tooltip showing over the picture.

## [1.4.3] — 2026-11-25

### Fixed

- An import from an export file that stopped can be carried on: Carry on no longer asks for an application password the site never had. It needs the uploaded file instead, and says so once the file is gone.
- Import: images in posts that come from the old site's uploads but weren't among the media brought are kept: downloaded into the library, or, when media stays on the old site, kept pointing at it, instead of being left out.
- A plugin's area is named by its own label in the menu, on the Tools page and as its page's title, with the plugin's name beside it.
- Choose an image: a new upload can be chosen straight away; Set featured image waits, saying so, until the image is prepared, then works.
- Editor: a title of two or more lines grows with its text and no longer shows a scrollbar.
- Editor: the side panel's fields and buttons fit the panel for a post with a long address, instead of running past the edge of the window.

## [1.4.2] — 2026-11-24

### Fixed

- Import into a site that already has content, from a second WordPress site for example, no longer stops at its first step. As WordPress's importer does: a category or tag Teme already has at the same address is the one the imported posts are filed under, left as it is; a post, page or author whose address is taken here gets the next free one (`-2`, `-3`); and a published post Teme already has, with the same title and publication time, isn't brought twice. The report says each time.

## [1.4.1] — 2026-11-24

### Fixed

- Development mode (`composer run dev`) shows pages again on Windows.
- The plan page of an import from an export file opens quickly however large the file is: its guesses are worked out once, when the file is read. A file uploaded with 1.4.0 can be uploaded again to get this.
- Import asks the old site again before saying it does not answer, and the warning has a Check again button, so a moment’s delay no longer turns off downloading the media.
- Saving code in Settings › Site code asks for your password in place when it is needed, keeping what you typed, instead of leaving the page with nothing saved.
- In the editor, pressing Enter in a new category’s name adds it, as the Add button does.

## [1.4.0] — 2026-11-23

### Added

- Import a WordPress site from its export file. On Tools › Import, Add a site offers Upload an export file beside Connect the live site: upload the .xml file from WordPress's Tools › Export, and nothing needs installing on the old site. The upload goes up in pieces and carries on after a dropped connection. A large file is read a part at a time, so a site of long posts full of blocks reads within a small worker's memory.
- The file's plan says what an export file can't bring (on a site that runs Polylang, its languages first: every post comes across in the default language and its old address with a language prefix redirects to the new one; then passwords and roles, where menus sit, redirects made by plugins, custom types Teme doesn't have (by the file's name for the type, "1 item" for one, and never WordPress's own records such as a theme's custom CSS, styles, templates and fonts, which are neither checked nor brought), site settings and widgets, spam comments) and asks for it: each author is matched by email to a person here, added with a role you choose, or credited to someone; media files are downloaded from the old site while it answers, or kept there as links (the report then says once how many stay there, with the posts' featured images among them, and the address check counts none of their old addresses as a problem); and the category and tag addresses are filled from the file's links, each with a No prefix choice for a site whose category or tag pages sit straight after its address (as Yoast's “Remove category prefix” makes them), chosen for you when the file's links show it; the examples under them use the file's own category and tag. Every item keeps its address. The old site's address pattern is read from its published posts only (WordPress gives an unpublished draft an address such as /?p=123), after the language's prefix on a site that runs Polylang.
- Bring what changed by uploading a newer file of the same site: what's new or edited comes across, what you changed here is left alone, and anything missing from the newer file is listed on the report, never deleted.
- Delete the uploaded file from the report. Teme deletes it by itself 30 days after the last import from it ended (teme:import:prune-files, run daily). What was imported stays.
- The editors' guide's Import from an export file, and the migration runbook's way through with a file.

### Changed

- Import brings the content, not the old site's structure, for a live site and an export file alike: it no longer brings or lists widgets, no longer asks which template each WordPress page template becomes (pages use the theme's default), and no longer asks where each menu goes. Menus and their items still come across, unplaced, and the report says once how many to place under Content › Navigation. Choices saved for these on earlier imports are ignored.
- The background workers restart themselves after a job only once they hold 512 MB, not Laravel's default 128 MB: resizing a large photo or reading a large export file no longer restarts a worker after nearly every job. Nothing to change on a running site: it comes with the image.

### Fixed

- Import: the old site's file addresses (`/wp-content/uploads/…`), originals and WordPress's resized copies such as `photo-300x200.jpg`, now redirect for good to the media library, for a live import and a file's alike: a resized copy to Teme's nearest size of the same picture, anything else to the picture at its largest or the file itself. One rule covers the whole folder, so no redirect is made per file, and a redirect you made yourself still wins. The address check no longer lists each of them as "not found": it says in one line how many now redirect, and a file the import didn't bring is still listed. While Teme is still making a picture's sizes, its old address asks readers to try again in a minute instead of answering "not found". No post, page or person can take an address under `/wp-content/`.
- Import: when Start asks for your password first, the import starts as soon as you've confirmed it, without choosing Start again, and the site's page opens at the Import step at once.
- Import: a live site whose tag pages have no prefix (no `/tag/` before the tag) keeps them that way, as a site whose category pages have none already did.
- Import: when the old site's front page comes across empty, because all it showed was layout Teme doesn't bring (a post list, a query loop, a theme's sections), the report says so first, naming those blocks, and the site isn't counted ready to switch until it's dealt with: show your latest posts on the home page in Settings › Reading, or rebuild the page.

## [1.3.3] — 2026-11-22

### Fixed

- Plugin link suggestions skip matches inside a code block (#536).
- Plugin link suggestions match whole words only, not inside longer words (#537).
- Plugin link suggestions link exactly the words they name, even words with letters such as İ that change length when compared (#539).
- A page chosen as the home page shares under the home page's title (as its browser tab shows), not the page's own name such as "Home". A social or SEO title of its own still wins.
- A content type, category or tag can no longer be given an address under `/themes/` or `/teme/`, where the web server serves theme and icon files: such pages were linked but answered "not found".
- A command or a page no longer waits half a minute when the database can't be reached: Teme gives up after 5 seconds (`DB_CONNECT_TIMEOUT`) and says so.
- Home greets you with your whole name, not only the first word.
- Long Settings group names in the side list wrap onto a second line instead of being cut off.
- An empty SEO title's placeholder is only the title the template makes, not "Using the title template:" as well.
- The design catalogue's sections fit inside the column at phone width instead of being clipped.
- The Themes Preview button goes through the catalogue, so it can be translated.
- Plugin table filters offer "All" as their empty choice instead of "Any" plus the label.
- On Plugins, Enable is now a clear primary button, no longer a grey shape that looks like the Disabled label beside it.
- The request sheet for a plugin or theme update says "The newest" instead of the raw version rule "Asked for *", and shows the version once it is known.
- Updating a plugin or theme installed from a Git address, a vendor's source or an upload now uses the source it came from, instead of always saying Packagist; one that was uploaded by hand says to upload the new version.
- Enabling a plugin that brings content types shows a short notice ("Added Showcase and 40 fields. Took over Documentation, keeping their items.") instead of every field by its key.
- The dialog that asks you to enable a plugin lists what it asks for with a check mark on each line, and says its public addresses in words ("Answers a form sent to /…") instead of "POST /…".
- Enabling a plugin from the console whose manifest can't be read now says so and why, instead of "No plugin is named".
- Enabling a plugin whose manifest names a route handler or a verifier that isn't in its code is refused, naming the manifest key, instead of failing later.
- Two plugins that require each other are refused, with a sentence naming the circle, instead of neither being enableable or disableable first.
- A background job of a plugin whose update is waiting for your agreement is cancelled instead of running.
- teme:plugins:schedules shows no next-due time for a schedule that can't run, and says why.
- A plugin that sends the AI something other than text is refused at once with a plain sentence.
- When a plugin's AI task is waiting for you to agree to it again, the refusal says so, instead of saying the plugin declares no such task.
- An inbox item from a plugin whose code starts with a digit is filed under that plugin, with its name and mark, instead of under Teme.
- The limit of 100 plugin notices an hour is counted in one step, so two processes can't both slip past it.
- The contracts reference lists every capability that gives a contract to a plugin (for example both content.insert and pages.insert for InlineScripts), not only the first.
- In Add plugin and Add theme, the form to add a Git address or vendor source stays out of the way once a saved source is chosen, behind an "Add another address" link.
- In Add plugin and Add theme, the saved-source choice and the other fields stay inside the sheet instead of running past its right edge.
- The installer's Composer runs no longer start with "Failed to set memory limit to 0 bytes", which headed every error shown for a plugin or theme request.
- Import: a post filed under a term Teme can't use for it comes across without that term instead of failing with "The selected terms.0 is invalid". Most often this is a post filed on WordPress under a category or tag of another language: the warning now says that term was left off.
- Import: a site that runs Polylang, connected through a Teme Companion older than 0.3.0, no longer comes across silently in one language. Analyze says the plugin is too old to bring the languages and names the version that can, and the import can't start until it is updated. A catch-up stops too, before it writes anything, rather than bring new posts and pages into the default language.
- Import › Choose: What comes across lists every kind the import brings, with its count from the site report, and the site's languages when it runs Polylang; a kind the report doesn't count says so instead of disappearing.
- Addresses made from titles and names in Hindi, Bengali, Thai and other scripts whose vowel signs are combining marks keep those signs (`/द-वेर्बेलिया-के-बारे-में/`, not `/द-व-र-ब-ल-य-क-ब-र-म/` or a Latin spelling without its vowels), for posts, pages, terms and people, and an imported WordPress address with them stays as it was. Addresses already made keep working as they are; importing such a site again brings WordPress's own address for the items whose addresses 1.3.2 had stripped of their vowel signs. Every address is stored in Unicode's composed form, the form a visitor's request is looked up by, so an address typed or imported in another form can always be opened and can't sit beside the same address in the composed form, and an address can't hold an invisible mark such as a variation selector.
- hreflang: a language's home page (or a type's archive) with nothing published in that language no longer lists the other languages' homes, which never list it back; search tools reported these as missing return links. The language switcher still offers it.
- Import: "Teme couldn't reach the site" says why when it can tell (the site didn't answer in time, its server refused the connection, its name doesn't lead to any server, or its HTTPS certificate couldn't be checked), and the log keeps it too.
- Import report: a table-of-contents block left out no longer claims Teme's theme draws its own table of contents (none does); it says a table-of-contents plugin can.
- Importing a types file: a type refused for its own reason (say `public: "yes"`) no longer adds a second, misleading error for each of its grants ("Grant 1: the file has no type film."); the type's own error is the one to fix.
- Import: bringing a post or page again keeps the block IDs of every block whose words didn't change (one changed word no longer gives every block a new ID), and a reusable block brought in again with the same words changes nothing in the posts that use it. A block whose only change is a number written another way, such as 10 to 10.0, now counts as changed and comes across.

## [1.3.2] — 2026-11-20

### Changed

- The image builds on serversideup/php v5.2.0 (was v4.5.1), for PHP's and nginx's newer security fixes. Its nginx now redirects `/index.php/...` addresses to the address without it, and answers 404 for a PHP script that doesn't exist instead of running a parent file. Nothing to change on a running site: update Teme as usual.

### Fixed

- Teme reads its plugin and theme directory: it shipped without the directory's public key, so it refused every list ("This Teme has no key to check the directory's signature with"). A server that set `TEME_DIRECTORY_PUBLIC_KEYS` itself is unaffected.

## [1.3.1] — 2026-11-20

### Fixed

- Plugins that require `teme/contracts` install again: Teme recorded its own contracts as `dev-main`, so Composer refused any plugin asking for contracts 1.x. They are recorded at their release version, 1.3.0.

## [1.3.0] — 2026-11-19

### Added

- Install plugins and themes from Teme's directory. Plugins › Add plugin and Themes › Add theme have a **Directory** tab: search the reviewed listings, see each one's screenshots, the permissions it asks for and the Teme versions it works with, and install it through the usual request and installer. Teme checks the directory's signature, refuses an older or expired list, and checks every file it reads against the signed list. **Use the directory** in Settings switches it off.
- A plugin's and a theme's manifest can give an `icon` and up to eight `screenshots` with captions; the Plugins screen shows a plugin's icon.
- New doors for plugins in `teme/contracts`: `HtmlToDocument` turns HTML into Teme's own document; `VerifiedDirectory` reads the checked directory (with the `directory.read` permission); `ContentWriter::unpublish()` takes a published item back to a draft; `Submissions` stores what a visitor sends from a public form as an item waiting for review (with the `content.submissions` permission, rate-limited).

## [1.2.0] — 2026-11-19

### Added

- The admin follows the approved design throughout the editor, Settings, People and the account pages, sign-in, Tools and the content screens, in one consistent look:
  - **Editor:** a single writing column, the toolbar's extra tools folded under More, and the side panel's sections redrawn.
  - **Settings:** a Settings hub of cards, each page in one frame with a side list of the Settings pages and the current page's sections, and "Find a setting".
  - **People and your account:** all seven views of People, your own row, the account pages in one frame with Profile, Security, Two-factor sign-in, Notifications and Preferences, and the signed-out pages (sign in, reset a password, the invitation, first run) in plain words.
  - **Error pages:** "not allowed" and "not found" are drawn inside the admin, with the menu kept.
  - **Tools:** the Tools hub under three headings; Jobs with Mine and Everyone's tabs and a state filter; Import's sites with their state and figures while an import runs; Backups with a coloured verdict, the list of kept backups and "Use this backup", and restoring in three steps; Redirects with State, Status and Origin filters and the 404 log as its **Not found** tab; AI activity with the month's figures and a budget bar.
  - **Content:** the lists with thumbnails, a status pill for In review, Parent and Template columns on Pages, and a read-only pages tree; the media library with chips for missing alt text, unused and imported files, and **Edit image** with the focal point and the crops the site makes; comments, categories and tags, taxonomies and types, menus and regions in the same frame.
- Home shows the site's figures in one row of five, Published, Drafts, Scheduled, In review and Comments waiting, across all the content you may list, however many types the site has.
- Themes can read the running Teme version: every theme view has `$teme['version']` and `$teme['release']`.
- A plugin can bring its own content types, taxonomies and fields: `contributes.types` in `teme-plugin.json` names a file in the format Settings › Types exports. While the plugin is enabled they work like any other type, in the menu, the lists, the editor, the site, search, sitemaps, feeds and the REST API.
- Settings › Types shows a plugin's types, taxonomies and fields with its mark and "Comes from" its name, and keeps them read-only: the plugin's updates change them.
- Enabling a plugin takes over a type, taxonomy or field already on the site under the same key, keeping its items and values, and says what it took over and changed. A field made here under another key is matched by its type and handle. Enabling is refused, in words, when a field would change kind while items hold values in it.
- An update's changed types file waits, like a migration, until someone runs **Run database changes**; a type its new file no longer has stays on the site as the site's own, with its items.
- Disabling a plugin hides its types from the menu, the editor and the site, whose addresses answer 404, and keeps every item; enabling it again brings them back as they were.
- Removing a plugin is refused while its types hold items, trashed ones included, saying how many and where.

### Changed

- Lists show 10 rows a page by default (Preferences offers 10, 25, 50 and 100), and show thumbnails by default.
- The date under Home's greeting ends with a full stop before the sentence that follows.
- A type or taxonomy can't take an admin screen's name as its plural, such as Plugins, Media or Settings, or another type's or taxonomy's, in any case: the words name the screen and suggest a name to use instead, such as "Plugin directory". This holds for types made in Settings › Types, imported, declared by code or brought by a plugin. A type already stored with such a name keeps working, and Settings › Types asks to rename it.

### Fixed

- Teme SEO 1.0.1: a better average position on Search Console shows as a good change; posts without a featured image are counted on their own in the Audit; Cornerstone is one line with **Change** in the editor; the area is named Teme SEO; Search Console draws clicks and impressions as two charts; the Audit table reads the problems already stored, so it stays within its time budget on larger sites.

## [1.1.1] — 2026-11-18

### Fixed

- Text fields show a visible focus ring again when clicked or reached with the keyboard.
- A field's label and its "Required" mark have a space between them.
- Signing out goes to the sign-in page instead of showing the public site in a frame over the admin.
- The editor's meta description is a three-line text area again.
- Row actions in lists show without hovering.
- Compare versions keeps the space between a removed word and its replacement.
- The admin's error pages draw in the admin's own font.
- Dates in the admin follow the site's time zone and the admin's language, for example "13 Nov 2026".
- A region's side panel in the editor shows the region's own checks.
- Settings › Updates says to paste the Dokploy API key below, instead of pointing to the page itself.

## [1.1.0] — 2026-11-18

### Added

- Sockets for search engine plugins, in `teme/contracts` at 1.1.0:
  - Editor checks: a plugin's checks run on the server when a version is saved and show after core's own, under the plugin's name.
  - A plugin's own tab in the editor's Search and social section, with its fields drawn by core and saved with each revision.
  - Head tags, JSON-LD nodes that merge into core's graph, and sitemaps of the plugin's own, each with a time budget; a failure is recorded on the plugin's row and the page carries on.
  - The developer handbook's new "Search engine plugins" page, with a worked example.
- The FAQ card: questions that open their answers without JavaScript, with headings that follow the page's outline.
- The Steps card: a summary, total time, materials and tools, then numbered steps with text and an optional image.
- The WordPress import turns Yoast's and Rank Math's FAQ and how-to blocks into these cards.
- Teme SEO 1.0.0, a first-party plugin in `plugins/seo`: internal link suggestions and cornerstone items in the editor, links in and out, orphaned items, a site audit, a titles and descriptions editor, a Search Console overview, and AI link ideas and keyphrase rewrites through the site's AI connection. In each language Teme ships.

### Changed

- The README names the address for reporting security problems.

## [1.0.1] — 2026-11-17

### Fixed

- The image's web container starts again: PHP-FPM, run as the site's own user in a container that starts as root, can open the container's error output. Install 1.0.1; 1.0.0's image was not published.

## [1.0.0] — 2026-11-17

_1.0.0's image was not published (its web container failed the release check). Install 1.0.1, which has every change below._

Teme 1.0. Plugins can now do most of what a site needs from them: reach outside services, keep their own settings, pages, tables and permissions, add to the editor and the public pages, use the site's AI, read and write content, and talk to each other. Plugins and themes install from the admin. Sites can be multilingual for readers, join the fediverse, keep media in object storage, and run on Dokploy or as one container on any host. **Update to 0.8.0-alpha.1 before this one.**

### Plugins

- Outbound requests can post forms, and a plugin may reach the hosts named in its own settings once the administrator agrees
- Feeds: a plugin can add feed links to the site and is told when the site's feeds change, for WebSub hubs and search engine pings
- Plugins can read the site's name, address and language
- Settings and actions: a plugin can save its own settings, run actions from its settings page, and show lists there; settings pages gain sections, conditions and repeaters
- Page insertions: content in the head, at the top and bottom of the body, between the items of a list, beside a theme's regions, and fixed to the screen's edge, as well as inside articles
- A plugin's inline scripts wait for approval before they run, and the people who may change site code are told when one waits
- Root files: a plugin can serve plain-text files at the site's root, listed when the administrator agrees to the plugin
- A plugin's own area in the admin, with its pages, tables, record forms, charts and actions, all drawn by Teme from what the plugin declares; up to five areas in the menu, the rest on Tools
- A plugin can declare up to three permissions of its own, and the administrator chooses which roles hold them
- Plugins can add columns to the content lists
- Editor panels: a plugin can add a panel to the editor that suggests changes to the article, which the writer uses or discards
- The site's AI for plugins: a plugin declares its AI tasks and asks the site's own AI connection, within a budget and a request limit set in Settings
- Content and people doors: plugins read published items, drafts for the person they work for, and the people who write on the site; they create, change, publish and schedule content and upload media for that person
- Jobs and schedules: a plugin declares background jobs and schedules, with progress, delays and one-at-a-time keys; scheduled runs act as the administrator who enabled the plugin
- Public routes: a plugin can answer its own addresses on the public site, with signed inbound posts verified
- Import socket: a plugin can import the WordPress data it declares during an import
- Hooks between plugins: a plugin can declare hooks of its own, send them, and require other plugins
- Notices: a plugin can declare kinds of notice and send them, including to the holders of its own permission
- A plugin can set attributes on the links an article draws
- A plugin's words, its manifest's included, translate from its own language files

### Installing plugins and themes

- Add plugin and Add theme in the admin: from Packagist, Git, a vendor's source, or a ZIP upload
- A separate installer carries each request out: staged, verified, switched in at once, and rolled back if anything fails; installed extensions are rebuilt after a Teme update
- Private Git and vendor sources, with their keys kept out of every report
- Forget a plugin whose code is gone
- `teme:extensions:request` and `teme:extensions:cancel` from the console

### Themes

- Regions take two new cards: Featured posts and Custom HTML
- A theme's manifest can link its home page and its author; only https links are shown
- Templates can read the page's language, its direction, and its other language versions
- The theme checker refuses a page with no H1 or more than one

### Languages

- Settings › Languages: the site's languages, in order
- The editor's Translations section links an item's language versions, and the lists show each item's language with a column and a filter
- Menus can be shown to one language's readers, with a language switcher
- Readers get each page in its language, with hreflang and sitemap alternates
- Settings groups can carry their words in other languages
- The import reads Polylang's languages and translations

### Fediverse

- Settings › Fediverse: people on Mastodon and other fediverse servers can follow the blog, and its authors when you turn that on
- New and changed posts are delivered, signed, with retries per server
- Replies come in as comments, moderated as any other comment
- The WordPress ActivityPub plugin's accounts, keys, followers and settings can be imported
- Plugins can read and send fediverse activities

### Management API

- Outside tools can sign in with a key at `/api/manage/v1` to upload media and create, publish and schedule content, each key acting as one person with only the abilities given to it

### Import

- Other addresses of the old site can be edited on the import screens

### Media

- Media can live in S3-compatible object storage behind a CDN, with originals kept private and downloaded through short-lived signed addresses
- `teme:media:bucket-check` checks the bucket, and `teme:media:move` moves media to it or back, resumable and verified
- ads.txt can redirect to an ad network's file

### Hosting

- Dokploy: install from Dokploy's template list, from the template repository `temecms/temecms-for-dokploy`
- Dokploy: the API key is entered in Settings › Updates, and the updater finds its service by App Name
- Dokploy: an update can bring the template's new compose file, but only one the template has released
- One-container mode: with `TEME_ROLE=all`, one container runs the web server, workers, scheduler, installer and updater, on any host that runs a container with a database and a volume
- The image reads `DATABASE_URL`, and keeps media, the page cache and extensions in one mount at `/var/teme`

### Documentation

- The developer handbook: a page for every plugin socket, a first plugin and a first theme, and the generated contracts reference
- `teme/testing`, a testing kit for plugins and themes, used by the handbook's own examples
- The development site page covers the scheduler and the queue worker
- Screenshots of Teme, made from demo content by a workflow
- A new README that shows Teme and how to run it

### Fixes

- A list's header stays in view while the page scrolls, and row menus use the shared menu (#285, #286)
- Relative plugin and theme paths resolve against the project, and a skipped enabled plugin says why (#339)
- The fields reference lists the No inserted content field (#343)
- Fixes to the fediverse, the import and the language screens found in review before release

### Upgrading from 0.8.0-alpha.1

For operators:

- Back up the site first
- Update the image to `1.0.0`
- The deploy runs 17 migrations after its backup; none breaks the previous release
- On Dokploy, the API key now lives in Settings › Updates; a site on the old Dokploy compose file keeps `TEME_DOKPLOY_TOKEN` working, and a token set on the server still wins

For plugin and theme authors:

- Require `"teme": "^1.0"` in `teme-plugin.json` or `teme-theme.json`

## [0.8.0-alpha.1] — 2026-11-15

The admin's new look: one design system for every screen and the frame every screen sits in, then every screen rebuilt on it, Home arranged by each person, and a plugin's own database tables (slice 5.2's first release). **Update to 0.7.0-alpha.2 before this one.**

### Added

- One look for the admin, light or dark, with Ember as its accent: the design system's colours, type scale, radii and shadows as tokens (`docs/architecture/design-system.md`). More contrast follows the computer's own setting
- Every shared control, overlay and surface restyled; new radio group, switch, field, text button, keyboard key, segmented control, tabs, progress bar and scroll area
- The admin's shell: a sidebar with a search button, folding sections, sub-entries and counts, foldable to an icon rail; between 768 and 1023 pixels the rail, with the full menu opening over the page; below 768 a drawer. A 60-pixel top bar with the page's crumbs (a switcher on hubs and sections), jobs, a site-status button and panel read from the status checks, the inbox and the account; on phones one status button for jobs, the site status and the inbox together. Controls are at least 44 pixels on touch screens
- Shared parts: status pills, term chips with "+N", Soon tags (a planned menu entry can carry one), plugin marks and icons, icon tiles, people's pictures, step bars, one notice, the empty, loading and failed states, a save bar that asks before leaving unsaved changes, and one fresh-password prompt
- Page patterns for lists, forms, settings, hubs and details; Tools › Jobs, a backup place, Settings › Languages and Tools are on them
- A design catalogue at `/admin/_catalogue` on local and test sites only
- A check that holds the admin to its design system, with a list of today's exceptions that may only shrink
- Every screen rebuilt on the design system: settings, people and your account, the sign-in pages, content lists, the editor, the media library, the Tools screens, plugins' own areas, and dialogs and menus that open from the foot of a phone's screen
- One choice-and-search control for tags, people and other lists; typing a new tag creates it where you may
- Content lists: numbered pages (to page 50, then Next and Previous), each row's actions in one menu with Undo after Publish, Trash and Restore, a column chooser, and cards on a phone
- The editor: a handle beside each block to move, duplicate or delete it, a block picker, Tools with up to three pinned to the bar for each person, Search and social as a box with tabs under the article, a compare page, and one media picker shared with every screen
- The media library on one page, with a details panel that saves as you leave each field
- Home, arranged by each person: in Customize, panels move by their grip or with Move earlier and Move later from the keyboard, take one of four sizes, and can be hidden; plugins' panels sit in their own section
- People's pictures, each person choosing their own; someone who manages people can remove one
- Plugins can have their own database tables: their migrations run in one transaction when the plugin is enabled, checked against the plugin's prefix and the tables it declares, and recorded on its row. A plugin with new migrations waits until someone runs Run database changes (or `php artisan teme:plugins:migrate`), and Remove its data… drops exactly the tables recorded for a disabled plugin, or one whose code is gone

### Changed

- The three looks and the high-contrast setting are gone; a look someone chose is no longer read
- Toasts sit at the foot of the page, in the middle
- The admin's icons that pages use at first load share one file, so a screen loads fewer files; the full icon set still loads only when the icon picker or an unknown icon needs it
- The design system's components share one file, so each screen loads far fewer files: the media screen 52 to 22
- Every word a person reads in the admin goes through translation, in American English
- Signing in with the dark scheme no longer fades the admin from light to dark (#283)

### Fixed

- The import no longer counts a dropped table of contents, a listing of other posts, or sharing and related-posts boxes as lost words (#287)
- The import names a refusal from a firewall or Cloudflare's bot check instead of blaming the account (#289)
- Removing a site's comments page by page no longer skips rows on large sites (#265)

### Deploy

- The deploy runs two migrations, after its backup: they add a picture column to accounts and a column recording plugins' migrations, and change no existing row

## [0.7.0-alpha.2] — 2026-11-14

The first release from Teme's public repository, `temecms/teme`, with its image at `ghcr.io/temecms/teme`. It is 0.7.0-alpha.1 with the update check moved to the public repository.

### Changed

- The hourly update check reads releases from `temecms/teme`. `TEME_GITHUB_TOKEN` is optional: it only raises GitHub's limit on requests (#3)
- When the repository can't be found without a token, the update check no longer asks for one

### Deploy

- A site on 0.7.0-alpha.1 or older still checks the old repository, so it won't offer this release by itself. Update it once by hand: set `TEME_IMAGE` and `TEME_UPDATER_IMAGE` to `ghcr.io/temecms/teme:0.7.0-alpha.2` and `TEME_IMAGE_REPOSITORY` to `ghcr.io/temecms/teme`, then deploy. From then on Tools › Updates offers new releases as before
- `TEME_GITHUB_TOKEN` can be removed

## [0.7.0-alpha.1] — 2026-11-13

Slice 2.5a: Bylines, the foundation. An item can credit several people, in order, and a person needn't have an account: a news agency, a guest writer, or a writer who has left. Deleting an account keeps the departed writer's name on their work, and their author page answers at the same address. There is no screen for credits yet: they are set from the console, and the screens come in a later release. With this release the foundations of every area are in place. **Update to 0.6.0-alpha.2 (or 0.6.0-alpha.1) before this one.**

### Added

- An item can credit several people, in order, and a person needn't have an account; deleting an account keeps the departed writer's name on their work (#396). Add a person with `php artisan teme:people:add` and set credits with `php artisan teme:bylines:set`
- API: `authors` is every person an item credits, in order
- Theme view data: `$authors` are the item's credits
- Export: a `bylines` file, and each item's `bylines`
- Privacy: a writer's name is kept on erasure, and exported, by the rule deleting an account keeps it: an item they own with no bylines, or a byline naming them. The answer to an erasure request says so

### Changed

- API: `author` is the first person an item credits. For an item that credits several people, `author` and `?author=` now mean the first credit and any credit, where they meant the owner
- Hooks: `CacheKeysFor::PERSON` names a person by an opaque ID: still the account's ID for anyone with an account, another ID for a person without one. Never read it as a number
- Author pages are faster on sites where one account owns very many items

### Deploy

- After deploying, run `php artisan migrate`: the migrations add the people and bylines tables and one index, and change no existing row
- Rolling back from this release to anything older shows the wrong author on the pages of people without accounts. After rolling back to 0.6.0-alpha.1 or 0.6.0-alpha.2: inviting or importing an account whose slug a person without an account (or a departed writer) holds answers a server error and changes nothing, until you roll forward; and an address recompute this release queued reruns the term and account pages on that release's worker, then ends (harmless)

## [0.6.0-alpha.2] — 2026-11-13

0.6.0-alpha.1 with its image. The tag 0.6.0-alpha.1 published no image: the release's own check of a fresh site expected a page where a new site now shows its holding page until the first account exists. That check now sees the holding page, makes the first account and then asks for the page. Everything in 0.6.0-alpha.1 below is in this release, with two fixes to the editor.

### Fixed

- The editor no longer loses the last words typed before leaving it. Leaving by a link, the way back or the browser's Back button saves first and waits for the save; a long article's last save is no longer dropped; and saves that arrive out of order can't put older words over newer ones
- The editor tells a lost connection from an ended session, and from a save the server refuses, and says which. It asks before leaving while the latest words are saved nowhere, in Teme's own dialog, and never when everything is saved. A save that doesn't answer within twelve seconds asks, where it would have held the page

### Deploy

- After deploying, run `php artisan migrate`: one migration adds a column to the autosaves, and changes no row

## [0.6.0-alpha.1] — 2026-11-12

The foundations release: what the next features are built on, with few new screens. Pages can sit under pages; a site can hold several languages; every block of an article has a permanent ID; a person's data can be exported or erased on request; every email is a declared notice; a new site's first administrator is made in the browser; and every public page carries a content security policy, in report-only to begin with. **Install this release before any later one:** a later release adds a kind of address that this release is the first to answer safely.

Slice 4.5: Page parents, the foundation. A page can sit under another page, with an Order among its siblings. Its address follows its parents (/about/team/), and renaming a page, or hiding or publishing it, moves every page under it, each old address answering with a redirect. A parent that isn't on the site never shows in an address, a trail or the API. Themes that draw a breadcrumb trail get the page's parents, and search engines the same trail; the read API gives a page's parent, its ancestors and its children. A WordPress site imported from now on keeps its page tree; one imported before gets it back with php artisan teme:import:page-parents. Choosing a page's parent in the editor, in Quick edit or in a Pages tree comes in a later release.

Slice 6.1a: The foundation for publishing one site in several languages. Every post, page and term now carries a language, and translations of one item are linked as versions of it, each its own item with its own address under a prefix such as /fr/, its own drafts, schedule and comments. Teme can add, change, hide and remove a site's languages, translate an item into a new draft, tell when a translation is out of date, and choose which content types and taxonomies are translated, but there is no screen for any of it yet: Settings › Languages is a placeholder, and the screens come in a later release. On a site with one language nothing readers see changes; the site's search, sitemaps, feeds, llms.txt and the read API's lists keep to its default language, and a hidden language answers nothing. A page with a parent, or with pages under it, can't be moved to another language.

### Added (4.5)

- Pages' address pattern is `/{parent}/{slug}/` by default: `{parent}` is the slugs of the page's parents that are on the site, and Settings › Addresses checks a pattern that holds it
- Renaming a page, moving it, or publishing, hiding or deleting it moves the addresses of every page under it, each old address sending readers on to the new one; more than 50 pages move in the background, shown in the jobs indicator, and each page answers at its old address until the job reaches it
- A page whose new address is already taken keeps its old one; a move of more than 50 pages names it in Tools › Jobs, an import in its messages, and Bring back in `php artisan teme:import:page-parents --notes`
- Deleting a page for good puts the pages under it under its own parent, in their order
- A WordPress import keeps the site's page tree, and lists the pages it left where they were, with why
- A page's trail runs through its parents, as does its BreadcrumbList for search engines
- The export gives each item its `parent_id` and `position`

### Console

- `php artisan teme:import:page-parents {address}` puts the pages of a site imported before back under their WordPress parents, in the background; `--notes` lists the pages that stayed where they are, with why

### Theme view data

- `ArticleView::$parent`, `$ancestors` and `$children`: the page's parent, the pages above it (the top first) and the pages under it (in their order, at most 100), each an `ItemLink` with its published title, its address and its type; only the ones on the site, and none for a type that doesn't nest

### API

- `parent_id` on every item is its parent's ID while the parent is on the site, else `null`
- `ancestors` on a full item: the items above it that are on the site, the top first
- `/api/v1/items?parent=<id>` lists the items under an item, and `sort=position` (with `parent` only) orders them as the site does
- `/api/v1/types` says `hierarchical: true` for pages

### Deploy (4.5)

- After deploying, run `php artisan migrate`: four migrations add each item's parent and position, and give pages the `/{parent}/{slug}/` address pattern unless a site chose another; no address moves. Nothing needs rebuilding

### Added (6.1a)

- Every item and term has a language, stored only when it isn't the site's default, and translations of one item are linked as its versions, one for each language
- A language other than the default has its own address prefix, such as `/fr/`: its items, terms, archives, search and home page answer under it, and the default language's keep their addresses
- The site's languages, each shown to readers or hidden while it is translated, are added, changed and removed through their own Operations; a hidden language's addresses answer as missing ones, and a language can't be removed while anything is in it
- Translate makes a draft of an item in another language from its published version, with its links pointed at their versions in that language and its terms at theirs, making the missing terms
- Link and unlink versions, move an item to another language (its address follows, the old one redirecting), and see when a translation is out of date with its source, then mark it up to date
- Trashing, restoring, publishing and deleting a version keep its group whole: a version restored when its language is taken comes back on its own, and says so
- Content types and taxonomies are translated until the owner says otherwise; one that isn't keeps every item in the default language, and a taxonomy that isn't shares its terms with every language
- Public pages say their language (`<html lang>` and `Content-Language`)
- The export's `contents` and `terms` (version 2) write each one's `language` and `translation_group`

### Contracts (6.1a)

- `SearchRequest::$language` (`@since 0.6.0`): the language a search is in, null for the default; a `SiteSearch` that ignores it searches every language, as before

### Deploy (6.1a)

- After deploying, run `php artisan migrate`: five migrations, each adding but the last two: the language and translation columns and their constraints, the constraints' validation, eight indexes built concurrently, then the one-language slug index and term key dropped. Nothing needs rebuilding: on a site with one language no search row waits
- Once a site has a second language, rolling back to a release before this one shows its other languages' items in the default language's lists and makes a hidden language readable. Update forwards instead.

### Added (block IDs)

- The editor and the importer give every paragraph, quote, code block, list item, task item and table a permanent ID, as headings and cards have. An article written before gets its IDs the next time it is saved; opening it saves nothing. A pasted or copied block gets a new ID when the article already holds its own. The read API's body JSON carries the IDs; nothing else public prints them
- Rolling back to 0.5.0-alpha.1 or 0.3.0-alpha.1 keeps every article readable and editable; the older editor drops paragraph IDs when it next saves an article, and the assistant's Use is refused on a paragraph saved with an ID until the site is updated again

### Added (5.6, notices)

- Every email and inbox notice Teme sends is one declared kind, and Account › Notifications lists the kinds a person may turn off, by channel, built from that list. The seven emails Teme already sent keep their words and share one layout. Backup, update, invitation and password emails are always sent
- A notice waiting in the queue is not sent to someone who turned its kind off, or was suspended, before it went out
- For plugin authors, a preview until 1.0: the contracts under `Teme\Contracts\Notices` declare a notice kind and send a notice

### Added (5.5, privacy tools)

- A person can ask for a copy of what the site holds about them, or for it to be erased, and whoever runs the site answers from the console: `teme:privacy:export` and `teme:privacy:erase`, each for an email address, and `teme:privacy:prune` daily. A request can be continued if it is interrupted
- Erasing a person keeps their comments' words and takes away the name, email, website, IP address and browser; accounts, the security log and the block lists are kept, each with its reason, and the person is told which. A comment another account wrote with that address is left alone
- A request is kept for a year with its address replaced by a fingerprint after 30 days; an export's files are deleted after 7 days
- What erasure can't reach is written down: backups, site exports already downloaded, the queue, logs, and a comment a connected WordPress import has not yet brought across. Restoring a backup older than an erasure brings the data back
- For plugin authors, a preview until 1.0: a plugin that holds personal data joins through the contracts under `Teme\Contracts\Privacy`
- The two emails that answer a request, the export and the erasure, are notice kinds that are always sent, in the shared layout; a plugin's reason arrives as plain words

### Added (6.4, the public site's security policy)

- Every public page carries a content security policy: scripts run only from the site itself, from Teme's own inline scripts and saved site code (each by its hash), and from the hosts a theme or a site-code entry declares. A script injected into a page is not run
- The policy starts in report-only, which blocks nothing: `TEME_PUBLIC_CSP` is `report-only`, `enforce` or `off`. `teme:csp:reports` lists what browsers reported, and the doctor warns when there is something to look at
- Settings › Site code: each entry has *This code also connects to*, for the outside sites its code reaches; the sites written in the code itself are found and shown
- A theme declares the hosts its pages load from in the `csp` member of `teme-theme.json`, and `teme:theme:check` refuses a template with an inline script or an `on…` handler

### Deploy (6.4)

- After deploying, run `php artisan migrate`. Leave `TEME_PUBLIC_CSP` at `report-only`, read `teme:csp:reports` for a few days, declare the hosts the site really uses, and only then set `enforce`
### Added (the first-run setup page)

- A new site's first administrator is made in the browser, at `/admin/setup`: the site's title, a name, an email address, a password and the time zone. The page asks for a setup code, which the deploy prints at the end of its log and `teme:setup-code` prints again, so a stranger who finds a fresh site can't take it. `teme:user:create` still works
- Until that is done, every public address shows a holding page, "This site is being set up and will open soon.", with a note for the site's owner; search engines are told the site is unavailable for now and not to index it. The read API answers a problem, and feeds, sitemaps and robots.txt a line of text
### Fixed

- A gallery, video, callout or imported-content card that is copied and pasted, or moved by cut and paste, keeps its settings exactly. Before, a list came back as text and text such as "2024" as a number, and the article then refused every save
- A site that has lost some of its media files can be restored again: the restore's safety backup no longer counts files that were already missing as a failure, says how many it lacks, and says so again if the restore later stops. When every media file is missing, which is how a media folder that isn't mounted looks, the restore stops before it replaces anything and says what to check
- Tools › Backups, just after backups are set up, gives one time for the first backup where it gave two that disagreed, and shows the first backup as it happens. It stops asking the server once that backup finishes or fails, and after ten minutes in any case
- Tools › Backups no longer says a read-back failed in the minutes after backups are set up: a read-back waits until a backup has finished, and its run is listed once, not twice
- A restore and a deploy can no longer change the database at the same moment: a restore holds the deploy's lock for as long as it runs, and is refused, before anything is written, while a deploy is running
- An address whose kind this version doesn't know answers "not found" for its page, its feed and its old addresses, and is named in words where an address clash is reported; it was read as the first account's author page. A later release adds a kind of address, so this release must be installed before it: an update that skips this release can't be rolled back onto an older one safely

## [0.5.0-alpha.1] — 2026-11-12

Slice 5.1: The plugin API's first release. A plugin is a Composer package that whoever runs the server adds to the site's build. Teme finds it and checks it, and runs it only once an administrator has enabled it and agreed to what it asks for. An enabled plugin hears eleven hooks after a change is saved, adds its own settings, Tools links and Status banners, and reaches services outside the site only through Teme's door, to the hosts it was granted. **The plugin contract** (5.1-0), **the hooks** (5.1a), **plugins found, checked, enabled and disabled** (5.1b), **a plugin's lists and doors** (5.1d), **the join** (5.1j) and **Site › Plugins** (5.1c). Stopping a part of a plugin that keeps failing, and the generated hooks reference, wait for a later release.

### Added (5.1-0)

- `teme/contracts` publishes the JSON Schema of `teme-plugin.json`, at `schema/teme-plugin.schema.json`, the three things a plugin can ask for (`content.read`, `media.read` and `http`), and the contracts for status checks and outbound requests.
- The permission `plugins.manage`, for administrators.

### Added (5.1a)

- `teme/contracts` publishes the hook contract, `Teme\Contracts\Hooks`, and eleven hooks, each a class of plain values.
- Teme announces changes to content, files, comments and settings. Each announcement is delivered after the change is saved and the page cache purged, and never after a change that was rolled back.
- A listener that fails is reported, and the other listeners still hear the hook.

### Hooks

- The first eleven hooks, a preview until 1.0: ContentSaved, ContentPublished, ContentUnpublished, ContentScheduled, ContentTrashed, ContentRestored, ContentVisibilityChanged, ContentDeleted, MediaStored, CommentStatusChanged, SettingsChanged.

### Added (5.1b)

- Teme finds every Composer package of type `teme-plugin` with a `teme-plugin.json` and checks it: its manifest, the Teme versions it works with, what it asks for, the hooks it listens for, and its code. A plugin may not use Teme's own code, or ask Composer or Laravel to load it on every request, since that would run it while disabled.
- `php artisan teme:plugins` lists the plugins with their version, state and why. `php artisan teme:plugins:enable <name>` says what a plugin asks for, and enables it when run again with `--agree`; `php artisan teme:plugins:disable <name>` disables it.
- Enabling checks the plugin afresh and records what was agreed to, for which version and by whom, in the security log.
- An enabled plugin starts on every request but a fixed list of safe pages and commands: signing in, the Security page and two-factor set-up, Site › Plugins, Tools › Updates, and the console commands that build, migrate or take down Teme. So a plugin that breaks the site can always be disabled.
- `TEME_DISABLED_PLUGINS` on the server keeps the plugins it names from starting, or every plugin with `*`.
- An update that asks for more than was agreed to leaves the plugin disabled until someone agrees: "Update :version is blocked: it asks for more access than you agreed to."
- A banner on Status when an enabled plugin can't run, and why.
- `php artisan optimize` caches the installed plugins (`teme:plugins:cache`), and the site's image does it when it is built.

### Added (5.1d)

- A plugin's `teme-plugin.json` can add settings, shown under Settings › Plugin settings; links on Tools, an outside link opening in a new tab; and status checks, whose banners sit below every banner of Teme's own.
- A plugin reaches outside services only through Teme's door: https to port 443, to the hosts it asked for and was granted, at public addresses only, following no redirect, within 10 seconds and 1 MB.
- A plugin reads every setting that isn't a secret, and only its own secrets.

### Added (5.1j)

- An enabled plugin's listeners hear the hooks, and its settings, Tools links and banners appear. When it is disabled, everything it added is gone from the next request; its settings' values are kept.

### Added (5.1c)

- Site › Plugins, beside Themes, lists every plugin with its state and why, under All, Enabled, Disabled and Needs attention. No plugin runs on this page, so one can always be disabled here.
- Enable opens a dialog that says plugins are trusted code, what the plugin asks to do and what it listens for; Teme asks for your password when you haven't typed it recently. Disable takes one click.
- The Status banner about plugins opens Site › Plugins.

### Added

- The admin's words now come from one list, `lang/en.json`, that PHP and the screens share, ready for other languages later. `__()` and `__n()` from `@/lib/i18n` read it in TypeScript, and a test fails on any new word a screen writes outside them.

### Deploy (5.1)

- After deploying, run `php artisan migrate`: it adds the `plugins` table and gives administrators `plugins.manage`.

## [0.4.0-alpha.1] — 2026-11-12

Slice 4.1: The theme contract. A theme author can now build against a surface that is written down and tested. **The contract on paper** (4.1a): the theme's manifest has a published JSON Schema, a generated reference lists everything a template can read, and a test fails when one of those values changes without a line in this file. **The theme's view data** (4.1b): a template gets a page's fields as part of the page, each listing card carries its item's fields, a term's page knows its parent and children, and no value a template reads is a Carbon or Laravel object. Until Teme 1.0 the contract is a preview: a value may change in a minor release, and each change is named here under *Theme view data*.

### Added (4.1a)

- `teme/contracts` publishes the JSON Schema of `teme-theme.json`, at `schema/teme-theme.schema.json`. Point a manifest's `$schema` at it for an editor's help. A test keeps the schema in step with what Teme checks.
- `php artisan teme:docs:theme` writes the theme reference, `docs/reference/theme.md`: each kind of page and the templates Teme tries for it, every value a template reads, and every `<x-teme::…>` component with its attributes.
- `docs/reference/theme-view-data.json` pins the values the reference lists. A test fails when one is renamed, retyped or removed without a line under *Theme view data* in this file.

### Changed (4.1a)

- A theme whose `teme-theme.json` names `parent` or `extends` can't be used, and Site › Themes says why: "Teme has no parent or child themes: copy the theme you would build on, and change the copy."

### Added (4.1b)

- Each listing card answers `$item->field('handle')` for its item, as an article does. A page reads its cards' fields together, never with one query per card.
- A term's page has the term's taxonomy, its parent and its children that hold published items, as `$page->subject->taxonomy`, `->parent` and `->children`. When a child gains or loses its published items, the term's page changes with it.
- The theme reference has a *Field values* table: what each field type gives a template as its value and its text, and when the field counts as empty.

### Changed (4.1b)

- A theme's composer may not return `language`, `direction` or `alternates`: Teme keeps these names for a page's language. Such a composer stops the page with an error outside production; in production the error is reported and the name is left out.

### Theme view data

- `ArticleView::field()` now gives a `FieldView`: the field's label, type, plain value and the text to print. `{{ $page->field('runtime') }}` still prints it; `->value` is the value itself, `->url` and `->image` what to link or draw.
- `ArticleView::shownFields()` may be called with no place: it then lists the fields shown before the article and after it, in order.
- Dates a template reads (`ArticleView::$published`, `$updated`, `$revised`, `ListingItem::$published` and date fields' values) are PHP's own `DateTimeImmutable`, no longer Carbon. `->format()` works as before.

## [0.3.0-alpha.1] — 2026-11-12

Slice 3.1: The Delivery API. With a switch in Settings › Search and social, apps, other sites and tools can read a site's published content as JSON at /api/v1: items of every public type with their fields, terms, images and body, terms and taxonomies, and the files they show, never anything a reader can't see. It is cached with the pages, so a change shows at once. A second switch publishes /llms.txt and a plain-text copy of each listed item.

### Added (3.1)

- `GET /api/v1/items`: published items of every public type, newest first (or oldest with `sort=published_at`), by cursor (`limit`, `after`, `links.next`), filtered by `type`, `term`, `author`, `published_since` and `published_before`.
- `GET /api/v1/items/{id}` and `GET /api/v1/items/by-path?path=`: one item in full, with its terms, author, featured image, the fields shown on the site, and its body as HTML and as Tiptap JSON with every link at its address now; a protected item without its words; anything a reader can't see answers 404 as if it never existed.
- `GET /api/v1` names the site; `GET /api/v1/types` and `/taxonomies` list the public types (with their archives, taxonomies and shown fields) and taxonomies; `GET /api/v1/terms` and `/terms/{id}` give terms with a count; `GET /api/v1/media/{id}` gives a file while a public item shows it.
- The page cache stores the API's answers like pages, under the same tags, so a publish, an edit or a visibility change purges both; an API address's key keeps its sorted query.
- Warming redraws only pages: API answers, `llms.txt` and `.md` pages wait for their next reader.
- `llms.txt` at the site's address lists the newest published items of each public type with a link to a plain-text copy of each; each listed item and the home page has a Markdown copy at its address ending `.md`; both are off until Publish llms.txt is ticked and nothing is listed while the site discourages search engines.

### Added

- An export now carries the site's own content types, taxonomies and fields as `teme-types.json`, named in the manifest as `types_file`; bring it in first with `teme:types:import`.
- A stored document accepts an `id` on paragraphs, quotes, code blocks, list items, task items and tables, as it did on headings. Nothing makes these IDs yet: this release only accepts them, so the release that makes them can be rolled back safely.

## [0.2.0-alpha.1] — 2026-11-10

Slice 2.1: Custom content types. A site makes its own kinds of content, such as Films or Recipes, without code, and they work like posts and pages. **Types in the database** (2.1a): a site's types are saved on the site, in a file `teme-types.json` that moves them from one site to another, with a lock for a site that changes them only by file. **The type builder** (2.1b): Site › Types makes, changes and deletes them. **Permissions of their own** (2.1c): a type can have its own six. **Archives across types** (2.1d): categories, tags, authors and dates list every type they hold, and Settings › Reading says which types the home page shows. **A listing page for each type** (2.1e). **Pages' own permissions** (2.1f).

Slice 2.2: Custom fields. A type gets fields of its own, such as a release date, a rating or a poster, made on a screen and shown in the editor and on the site. Slice 2.3: Custom taxonomies. A site makes its own ways of grouping content, such as Genres or Studios, beside categories and tags.

### Added (2.2)

- Site › Types › a type › Fields adds, changes, reorders, removes and restores the type's own fields, Posts' and Pages' included: text, long text, number, choice, yes or no, web address, date and time or a date alone, media, and one item of the site
- The editor shows a type's fields in Details, under the body; a required field must be filled in to publish or schedule, never to save a draft
- A field can be included in site search, and the default theme lists the fields set to show, after or before the article, with their labels, leaving out empty ones
- Removing a field hides it and keeps every item's value; restoring it brings both back. A field's kind never changes once it is made
- `teme-types.json` carries a type's fields, and an import adds and updates them and never removes one
- The type's own page says which fields it has, with Manage fields

### Added (2.3)

- Site › Taxonomies lists the taxonomies built into Teme and the site's own, and makes, changes and deletes the site's own: names, flat or nested, the types that use it, its place in the admin, and whether its terms have public pages
- A taxonomy made a moment ago has its term screen, its picker in the editor and its public pages at once
- `teme-types.json` carries a site's taxonomies with its types and fields, in one import
- A banner on Status when a saved taxonomy can't be used, and why

### Changed (2.1f)

- Pages are written by editors and administrators only, as in WordPress: authors and contributors no longer start, edit, publish or delete pages, those they wrote before included; those pages keep their author's name and editors look after them, and a page an author scheduled waits on Home for an editor
- Administrators and editors get the permissions `page.create`, `page.edit.own`, `page.edit.any`, `page.publish` and `page.delete.any` (administrators also `page.delete.own`) on a site that is updated; run `php artisan migrate`

### Added (2.1f)

- Site › Types › Pages says "Pages have permissions of their own."; the editors' guide says pages are written by editors and administrators

### Added (2.1e)

- Each public type with an archive page has a listing of its own, such as `/films/`, newest first, with a feed at `/films/feed/` and an entry in the sitemap
- Settings › Addresses sets each archive page's address and says what holds it when something else does; a moved page's old address sends readers to the new one
- Settings › Search and social sets each archive page's title and hides it from search engines

### Added (2.1d)

- Settings › Reading says which types the home page and the main feed list; a category, tag, author or date page lists every type that belongs there
- Feeds and sitemaps carry the same types as the pages they belong to

### Changed (2.1d)

- A page's `{category}` address comes from its own type's first category-like taxonomy, and only that taxonomy's terms move addresses

### Added (2.1c)

- A type can have its own create, edit own, edit any, publish, delete own and delete any permissions, each role starting with what it may do now; Site › Types shows who holds each
- `teme-types.json` carries those grants, and an import keeps a site's own

### Added (2.1b)

- Site › Types lists the types built into Teme and the site's own, and makes, changes and deletes the site's own: names, icon from every Lucide icon, admin and public address, what it supports, taxonomies, comments, public, search, archive page and one item only
- A type that holds one item only opens that item from its menu entry, and refuses a second
- The types file downloads from Site › Types

### Added (2.1a)

- A site's own content types are kept in the database, and a type made a moment ago has its screens, addresses and settings at once
- `php artisan teme:types:export` and `php artisan teme:types:import`, which write and read `teme-types.json`; an import adds and updates and never removes a type
- `TEME_TYPES_LOCKED=true` stops anyone changing types in the admin, so they change where they are made and arrive by `teme:types:import`
- The permission `types.manage`, for administrators
- A banner on Status when a saved type can't be used, and why

### Deploy (2.1 to 2.3)

- After deploying, run `php artisan migrate`: it adds the tables of types, taxonomies and fields, `types.manage`, the pages' six permissions and a wider address column
- A site whose authors or contributors wrote pages should say so to them before the update: they no longer can

## [0.1.0-rc.19] — 2026-11-10

Two fixes from the first updates a live site made from Tools › Updates.

### Fixed

- Tools › Updates no longer shows a white "404 page not found" box while the site restarts during an update: it keeps what it showed and asks again. It also keeps refreshing at full speed when its tab is in the background
- The default theme works with every Teme before 1.0. It asked for 0.1.x alone, so the first 0.2.0 release would have found it incompatible and drawn sites without their theme

## [0.1.0-rc.18] — 2026-11-10

One fix, found by the first update a live site made from Tools › Updates.

### Fixed

- On a site with the page cache on, a deploy now records itself. Before, Tools › Updates said "No deploy recorded yet" after real deploys, and an update asked for from the admin switched the site to the new release, waited at its first step for an hour, then put the release before back

## [0.1.0-rc.17] — 2026-11-10

A small release, and the first one a live site updates to from Tools › Updates.

### Fixed

- The box that asks for your password again, when inviting someone and on Tools › Backups, no longer says your password confirmation has expired when you had not been asked yet. It says "Type your password to carry on."

## [0.1.0-rc.16] — 2026-11-10

Updating from the admin, on Dokploy. Proved in tests against a stand-in for Dokploy; its first run on a live server follows this release.

### Added

- Tools › Updates: **Update to …** asks for your password, then updates the site and shows each step as it happens. It waits for a quiet moment, when no backup or job is running, for up to 15 minutes, and switches back by itself if the new release isn't healthy
- **Roll back** on Tools › Updates returns to the release before, and a request the updater hasn't started can be cancelled
- An `updater` service in the Dokploy file, which carries the update out through Dokploy: it changes only the image setting and deploys. The Dokploy guide has its settings, the short outage while the service deploys, and what its token can do

### Changed

- The Dokploy file gained the `updater` service and its settings. A site installed from the earlier file replaces its Compose file once, by hand, and adds the settings: see Updating from the admin in the Dokploy guide
- On plain Docker Compose there is no updater yet: Tools › Updates shows the steps to update by hand

## [0.1.0-rc.15] — 2026-11-09

Fixes from the first days on a live server, the standard Dokploy install, and the updater's groundwork.

### Fixed

- Refreshing the editor, or opening it from a pasted address, no longer answers 502: the page no longer sends one preload header per script file, and the image's web server allows larger headers
- Inviting someone works after Teme asks for your password again: the password is asked inside the invite dialog, and the invitation is sent straight after, with its notice or the email's error

### Added

- Teme on Dokploy as one Compose service, `docker/compose.dokploy.yml`, with its guide: its own database and limited login made on every deploy, the passwords in the service's settings, and limits on CPU and memory
- The updater's groundwork: an update can be requested and cancelled from the server's command line, and a separate updater carries it out step by step and switches back if the new release isn't healthy. It isn't connected to a hosting panel yet, so it changes nothing on a server
- A restore ends any update the restored database still holds open

## [0.1.0-rc.14] — 2026-11-08

Distribution, part 1: Teme knows which release it runs and tells administrators when a newer one is out. The first release with its own version in the image and its notes on GitHub.

### Added

- Tools › Updates: the release this site runs, the releases after it with their notes, when Teme last asked for them and what went wrong, the deploys, and how to update by hand. Its Update button comes with the updater, in a later release
- A banner on every admin page, for administrators, when a newer release is out; a warning when one carries security fixes
- An hourly check of Teme's releases on GitHub. It sends nothing about the site, follows the version this site runs (pre-releases until v0.1.0), and can be switched off with `TEME_UPDATES_CHECK`
- Every `php artisan teme:deploy` is recorded: the release, the outcome, how long it took, the migrations and its backup
- Each image knows its own version and commit, and every version tag becomes a GitHub Release whose notes are this changelog's section

### Changed

- A backup taken while an update deploys restores onto the release it came from, and an old backup that says 0.1.0 is never read as v0.1.0
- A development build that isn't a release follows the pre-release channel
- The Settings menu stays in view while a long settings page scrolls
- Importing from WordPress reads media twenty at a time, and rides out about an hour of the old site not answering

### Fixed

- Tools › Updates opens before the first check and when checks are switched off

## [0.1.0-rc.13] — 2026-11-04

Slice 1.13: Deployment and the full test migration. Teme ships as one image with a Compose recipe and updates a site with one command. **The edge and the start** (1.13a): secrets from files, only the proxies named trusted, only the site's own host answered, and HSTS and secure cookies in production. **Health and the doctor** (1.13b): `/up` checks the database, the migrations and the shared folders, and `php artisan teme:doctor` checks the server, with a banner when the scheduler or the queue stops. **`teme:deploy`** (1.13c): an update under a lock, backed up first when migrations wait. **The image, the recipe and CI** (1.13d). **The operators' guides and the migration runbook** (1.13e). **The editors' guide** (1.13f). **The proof** (1.13z) compares two servers line by line after a restore, and gives a version tag the image already proved.

### Changed (Teme’s name and icon)

- Teme’s own name and icon: the README is Teme’s, the project is `teme/teme`, and Teme’s icon marks the admin’s browser tab and phone icon until a site uploads its own, with “Powered by Teme” at the foot of the sign-in screens; a site’s public pages never carry it (I-3287, I-3288)

### Added (1.13z)

- `php artisan teme:site:fingerprint`, which writes each table's rows and what a sample of the site's addresses answer, with the site's own address made neutral; with `--compare`, it asks this site for every address another server's fingerprint lists and says whether the two match
- A version tag on a commit whose image is already built gives that same image its version, digest and all, instead of building it again

### Added (1.13f)

- The editors' guide, `docs/guides/editors/`: signing in, your account, writing, publishing and scheduling, revisions, finding, editing and trashing items on the lists, media, organising, comments, redirects, the main settings, the page cache, the Status banners and backups, each task in the admin's own words and checked against the admin by tests

### Added (1.13e)

- The operators' guides, `docs/guides/operators/`: installing with the Compose recipe, configuring, the database role, sizing, proxies and HTTPS, Cloudflare, Dokploy, Coolify and a plain VPS, updates and rollback, backups, restoring and moving, troubleshooting every check the doctor makes, and the migration runbook; each page says how far it is proved
- `docker/compose.proxy.yml`, Traefik in front of the recipe on a server with no panel

### Added (1.13d)

- Teme's image, built in stages on serversideup/php with PostgreSQL 18's tools, restic and SSH's client checked as it is built; its code read-only and only `storage/` writable; gzip, and year-long caching of files whose address changes with their content
- `docker/compose.yml`, the recipe: one image in the roles deploy, web, worker, worker-long and scheduler, PostgreSQL with a role that isn't a superuser and the spare database for test restores, and Valkey for the page cache if wanted
- The image workflow: the image built, scanned by Trivy with an SBOM, the recipe started and deployed twice at once, the site checked, and the image published to GitHub's registry by commit and by version, never as latest

### Added (1.13c)

- `php artisan teme:deploy`, which checks the server with the doctor, takes a lock a second deploy waits for, backs the site up when migrations wait and backups are set up, migrates, queues the rebuilds a release asks for, restarts the queue's workers, and clears and warms the page cache; with `--check`, `--json` and an exit code for each outcome
- A new site's four roles come from its migrations

### Added (1.13b)

- `/up` answers 503 when the database, the migrations or the shared folders aren't right, and says why only in the log
- `php artisan teme:doctor`, which checks this server and says how to fix what isn't right
- A red banner for administrators when the scheduler has stopped, or queued work waits with no worker to take it

### Added (1.13a)

- Every secret Teme reads may come from a file, as `APP_KEY_FILE` and the others
- In production: the private networks trusted as proxies unless told otherwise, a request for any host but the site's refused, HSTS, Secure cookies and a `__Host-` session cookie; Teme refuses to start without `APP_KEY`, or with sessions kept anywhere but the database

### Changed (1.13d)

- Teme requires PHP's `intl` extension (#136)

### Changed (#152)

- The writing area fills the room, and Search and social starts closed and opens in place

### Changed (#119, Part 1)

- The list header’s filters on one line, the Date control, Screen options as a panel, and the month counts

### Changed (#149)

- Titled panels, a Save bar that says what it saves, and fields that fit their values on every settings page

### Changed (#154)

- Row actions as links under each title, the rest under More, on every list

### Fixed

- The setup script points Playwright's wanted Chromium at the one the sandbox has, whatever the revisions
- The setup script reads PHPStan's commit from composer.lock
- Worker-long runs with the other roles, now the long queue has its own connection
- The spare database empties itself on a fresh session when the restore's own one can't
- The lock lets go by asking even when the work broke its session's transaction

## [0.1.0-rc.12] — 2026-11-02

Slice 1.12: Backup and restore. Every night Teme backs the site up, its database and its media with images in every size, encrypted with restic, to each place backups are kept, a folder on this server, S3-compatible storage or an SFTP server; it checks each backup where it lands, reads a seventh of them back every night and restores the newest into a spare database every week; it opens with a recovery key Teme shows once and never keeps; and `php artisan teme:backup:restore` puts the site back, on this server or on a new one under another address. **The seam** (1.12a) holds the records, the lock and the settings; **re-encrypting secrets** (1.12b); **keys and places** (1.12c); **the backup run** (1.12d); **verification and alerts** (1.12e); **restore** (1.12f); **the export** (1.12g); **Tools › Backups** (1.12h); **Back up now** (1.12i). **The proof** (1.12z) backs up and restores a site of 40,000 images, every step timed.

### Fixed (#188)

- A WordPress password's hash, upgraded at sign-in, keeps the person signed in: Laravel 13.39 records the password's fingerprint at sign-in, and the upgrade changed it

### Changed (#130, #163, #188)

- Laravel 13.39 and the other Composer, npm and GitHub Actions updates since rc.11, every `@radix-ui` package among them

### Changed (#176)

- The admin in plain words, from the wording pass: each screen names the item and the person rather than "article" or "user", and says what happens without internal terms such as restic, prune, tombstone or a console command
- The editor's refusals say what's wrong in a sentence, without the document's path; the side panel reads "Post settings" or "Page settings"
- Notes sit under their section's heading, before the list, rather than above the pager, and links that act are buttons: Open inbox, Set a budget, Change log settings, Choose the home page and others
- The sign-in, password-reset and two-factor messages are Teme's own

### Added (1.12z)

- `php artisan teme:bench:backup`, which builds a synthetic site of images (40,000 unless told otherwise), backs it up, backs it up again after a night’s change through Back up now, reads it back, prunes it and test-restores it, and times every step

### Added (1.12i)

- Back up now on Tools › Backups: a backup that waits its turn and starts within a minute, followed step by step on the screen and in Tools › Jobs, with Cancel and Retry
- The nightly backup is a job in Tools › Jobs, and every backup alert also reaches each administrator’s inbox
- A restore ends the jobs the old server left open

### Added (1.12h)

- Tools › Backups, for administrators: whether the site is safe, in one sentence first; the places backups are kept, with Test, Change and Remove; the latest checks in words; the recovery keys, with Check, Add and Replace; and when backups run and what’s kept
- Setting backups up from the browser: the first place, then the recovery key shown once, with a page to print, and two of its groups typed back
- After a restore, the screen asks whether this server is now the site or a copy, and keeps its places paused until someone says

### Added (1.12g)

- `php artisan teme:export`: the site’s content, people, terms, media records, comments, menus, redirects and settings as NDJSON files with a manifest, and the media’s originals beside them, in the format `docs/reference/export.md` describes; it carries email addresses, never commenters’ IP addresses, password hashes or secrets

### Added (1.12f)

- `php artisan teme:backup:restore`, which puts a site back from any complete backup, on this server or on a new one under another address and `APP_KEY`, behind maintenance mode and after a safety backup, and refuses before it writes anything when the backup can’t be restored here; `php artisan teme:backup:list`; and `php artisan teme:backup:restored`, which says whether this server is now the site

### Added (1.12e)

- Every night a seventh of each place’s backups is read back, and every week the newest backup is restored into a spare database and its rows and 50 of its files compared with its manifest; `php artisan teme:backup:verify`
- The site’s backup health on every admin page, for administrators: red when backups aren’t set up, the newest is too old or a check failed; amber while every place is on this server
- An email to every administrator when backups start failing, at most one a day while they keep failing, and one when they’re fixed

### Added (1.12d)

- Nightly backups, and `php artisan teme:backup:run`: the database and the media, images in every size, with the site’s key and a manifest, to every place, checked where they land, and kept for 7 days, 4 weeks and 12 months; deleting a file waits while a backup runs

### Added (1.12c)

- Places to keep backups: a folder on this server, S3-compatible storage or an SFTP server, each locked with the machine key and the recovery key typed once; a recovery key shown once and never kept, more recovery keys, and a machine key the server keeps; `php artisan teme:backup:setup`, `teme:backup:destinations` and `teme:backup:key`

### Added (1.12b)

- `php artisan teme:secrets:reencrypt`, which writes every value Teme encrypts again under this server’s `APP_KEY`, opening each with an old key; a restore calls it, so a site moved to a new server still reads its two-factor secrets, its keys and its reader passwords

### Added (1.12a)

- The permission to manage backups, for administrators only; `php artisan teme:backup:tools`, which says whether restic and PostgreSQL’s tools are installed at versions Teme can use

### Deploy (the list header)

- After deploying, the operator runs `php artisan teme:counts:rebuild` once on each site, so the month counts behind the lists' Date control take in what was saved while the deploy ran (`--check` reports the drift first)

## [0.1.0-rc.11] — 2026-10-29

Slice 1.11: Import. A WordPress site comes across whole through the Teme Companion plugin, version 0.2.0 or later: its people, categories and tags, files, posts and pages, comments, menus, settings and redirect rules, with every old address kept or sent on, and a report that gives everything an outcome. **The seam** (1.11a) runs an import in the background, item by item, and carries it on from where it stopped; **passwords** (1.11b); **Audio and Video cards** (1.11c); **the downloader** and Import images (1.11d); **people, categories and tags** (1.11e); **the converter** for blocks (1.11f) and for classic content and shortcodes (1.11f, part 2); **Tools › Jobs and the inbox** (1.11g); **files** (1.11h); **the Imported content card** (1.11i); **posts and pages** (1.11j); **comments** (1.11k); **menus** (1.11l); **addresses, settings, redirects and the address check** (1.11m); **the second pass, the fidelity check and catch-up** (1.11n); **Tools › Import** (1.11o); **the header's jobs and bell, Select all matching and Account › Notifications** (1.11p); **Uploaded for** (1.11q); **private and password-protected posts** (1.11r); **links by ID** (1.11s); **menu headings** (1.11t). **The proof** (1.11z) imports a site through every step and asks it for every old address, and times an import of 50,000 posts and pages, stopped and carried on. **Ten fixes** followed the first import of a real site, a local copy of a WordPress publication with 3,578 posts and pages (#139 to #161).

### Fixed (#139)

- Importing a WordPress paragraph block whose HTML holds another paragraph, a list or a table inside its paragraph keeps every word, each part in its own block, as the browser showed it

### Fixed (#140)

- A damaged image is refused with what to do about it, “This file looks like an image but can’t be read”, instead of an unexpected error; on import it’s a warning on the attachment, and the import carries on

### Fixed (#141)

- A download that fails because the other site’s HTTPS certificate isn’t trusted (expired, self-signed or for another name) says so and what to fix, rather than that Teme couldn’t reach the site; it is tried once, never over plain http, and a full import tries it again

### Changed (#143)

- An article may hold 20,000 parts and 1 MB, up from 5,000 and 512 KB, so long name lists import and save; the refusal names the limit it met

### Changed (#144)

- A WordPress subscriber who has published posts comes across as a contributor, keeping their password and their posts, so their byline and author page survive; a subscriber with none still stays behind. On a site imported before this change, the next import brings them across and the next full import gives their posts back

### Fixed (#146)

- An image’s sizes can no longer be made twice at once by two queue workers: they run on a queue of their own, `long`, whose worker waits six minutes before handing a job on. A server now runs two workers: `php artisan queue:work` and `php artisan queue:work database-long --queue=long`

### Fixed (#150)

- Add new opens a new, empty draft in the editor straight away, with the cursor in its title, from Posts, Pages, Home and the command palette; there’s no title to type first
- A draft can be saved before it has a title; it’s listed as “(no title)”, and its address comes from the first title you give it

### Fixed (#151)

- In the editor, the toolbar and the side panel stay in view however long the article is: the article scrolls in its own column, and the side panel scrolls on its own
- The menu folds as the editor opens, unless you unfolded it there; the editor remembers your choice, and every other screen keeps its menu as you left it

### Fixed (#157)

- An import’s messages no longer promise that the next import tries a failed item again: they say a full import does, since a catch-up fetches only what changed on WordPress
- A catch-up’s report says how many items that failed before it didn’t try again, and that a full import retries them

### Fixed (#161)

- The query-plan tests no longer fail now and then when PostgreSQL reads an index by a bitmap scan; those that claim an order rule bitmap scans out

### Added (1.11z)

- `php artisan teme:import:walk {address}`, which asks the site for every old address of an imported WordPress site, as a reader would, and lists any that doesn’t answer
- `php artisan teme:bench:import`, which imports a synthetic site of 50,000 posts and pages and 100,000 comments into a benchmark database, stops it halfway, carries it on, and times every step
- The scale benchmark measures the media library’s Uploaded for filter

### Added (1.11t)

- A menu can hold a heading: a label with no page of its own that opens the items under it

### Added (1.11s)

- A link in an article to a category or tag page, an author’s page or a file in the library is stored by what it leads to, so it keeps working when a category is renamed, the address settings change or the site moves; the editor’s link box finds categories, tags, authors and files as well as articles

### Added (1.11r)

- Private posts and pages, which only the people who may edit them can read, and password-protected ones, which ask readers for a password first; neither appears in feeds, sitemaps, search or related posts, and the page cache never keeps a protected page
- Visibility in the editor’s Publish panel: Public, Private or Password protected

### Added (1.11q)

- Uploaded for: each file remembers the post or page it was uploaded for; the library filters by it, the file’s details name it beside Used in, and the editor’s uploads record it

### Added (1.11p)

- The header’s jobs button, showing background work running or failed, and the bell, showing unread results in your inbox
- Select all matching on the content lists: an action on every item a filter matches, confirmed first and run as one job you can follow in Tools › Jobs
- Account › Notifications, where each person’s notification choices now live, moved from Preferences

### Added (1.11o)

- Tools › Import, step by step: connect a WordPress site, see what will come across and what won’t, make the choices, run the import, check every old address, and read the report, with a file of everything and a file of what needs attention; carry on a stopped import, run a catch-up, or forget the site’s password

### Added (1.11n)

- After everything has come across, links and reusable blocks are resolved to what they lead to; each post and page is compared with what WordPress showed, and one that lost words is flagged with where
- A catch-up brings only what changed on WordPress since the last import, and lists what was deleted there

### Added (1.11m)

- The old site’s address settings come first, then its title, tagline, time zone, date formats, feeds, discussion settings, home page, posts page and posts per page
- Redirect rules come from Redirection, Rank Math, Yoast SEO Premium, Safe Redirect Manager and Simple 301 Redirects, patterns converted where they fit and listed where they don’t
- The address check asks the site for every address WordPress lists, and lists each that doesn’t answer with a page or a redirect

### Added (1.11l)

- Menus come across into Navigation, in the theme’s places you choose; widgets are listed by sidebar

### Added (1.11k)

- Comments, pingbacks and trackbacks come across in their threads, and WordPress’s comment-page addresses lead to their comments

### Added (1.11j)

- Posts and pages come across with their authors, dates, status (scheduled ones with their time), excerpts, categories and tags, primary category, template, sticky, discussion and the SEO plugin’s fields; their old slugs and old dates keep answering

### Added (1.11i)

- The Imported content card holds what Teme can’t convert, cleaned, with Convert, Keep and Delete in the editor

### Added (1.11h)

- Files come across as their originals, never WordPress’s resized copies, each once; every old file address and attachment page leads to the file or to its post

### Added (1.11g)

- Tools › Jobs lists background work with its progress, and lets you retry or cancel it
- An inbox holds each person’s results of background work

### Added (1.11f)

- Posts written in WordPress’s block editor or its classic editor become Teme’s own content; captions, galleries, embeds, audio, video and playlists become their cards, and everything else is listed by name in the report

### Added (1.11e)

- People come across with their roles mapped to the nearest of Teme’s; someone already here is matched by email
- Categories and tags come across with their parents and descriptions

### Added (1.11d)

- Import images: an article pasted from another site offers to bring its images into the library, through a downloader that reaches only public addresses and checks what each file really is

### Added (1.11c)

- Audio and Video cards play a file from the library, with a poster and caption tracks for video and a transcript for audio; Media accepts WebVTT caption files

### Changed (1.11b)

- People who come from WordPress sign in with their WordPress password, which Teme turns into its own kind of password hash at their first sign-in

### Added (1.11a)

- An import runs in the background, each item on its own, and carries on from where it stopped; `php artisan teme:import` for the server’s operator
- The Run imports permission, for administrators

### Fixed (1.11d)

- Pasted images no longer disappear (#5)

### Fixed (since beta.10)

- A menu item typed as this site’s own address still finds the article it names, now that links are stored by ID (issue 31)

## [0.1.0-beta.10] — 2026-10-15

Slice 1.10: AI, and the admin as drawn. **AI** in eight parts: **the seam** (1.10a), one contract for any AI service, a record of every request without its words, and the switch that turns AI off; **services and keys** (1.10b), Anthropic, OpenAI, DeepSeek and OpenRouter; **asking and using** (1.10c), the assistant beside the editor; **Tools › AI activity** (1.10d); **Settings › AI** (1.10e); and three tasks, **rewrite** (1.10f), **alt text** (1.10g) and **metadata** (1.10h). **The parity sweep** in ten parts brings the admin to its design: the shell (1.10p1), the menu and Settings' navigation (1.10p2), settings where they belong (1.10p3), Site › Themes (1.10p4), the content lists (1.10p5), People (1.10p6), Categories and Tags (1.10p7), the editor (1.10p8), Media (1.10p9), and Navigation, Regions and Preferences (1.10p10). **The full pass** (1.10z) compares every screen with the design, proves the AI's acceptance criteria, and measures the AI record at 10 million requests.

### Added (1.10z)

- The scale benchmark seeds 10 million AI requests over 13 months, and measures Tools › AI activity's first page, a page halfway down, a month, a person's month and a task's month at that size, with the categories' and tags' tab counts and the media library's months
- The featured image in the editor shows its licence beside its credit
- Every admin screen is opened in a real browser on each test run, and must open without a script error

### Removed (1.10z)

- The unused navigation-menu component and its `@radix-ui/react-navigation-menu` package

### Added (1.10p10)

- Navigation: each menu's row actions in a menu, breadcrumbs back to Navigation, "Create menu" and "Save menu"
- Regions: rows kept from themes not in use, listed as Unplaced; each region's limit on blocks; the region's name and the theme that uses it as the heading
- Preferences: the look, the colour scheme and high contrast apply as you choose them

### Added (1.10p9)

- The Media screen as designed: an Upload button and a drop anywhere on the page, one upload queue with its progress, Cancel and Clear, Type and month filters, and the details panel always there
- A licence for each file, beside its credit
- Move to trash, Restore and Delete permanently at the foot of the file's details, each confirmed

### Added (1.10p8)

- The editor's state, as a chip in its bar
- Share as a pane of the editor
- One Publish row, with Visibility and an Author select for whoever may change who wrote an item
- The featured image's credit under it, and a "Missing" mark when it has no alt text

### Added (1.10p7)

- Categories and Tags as tabs of one screen, under Posts, each tab with how many it holds; whole branches of categories; the full add form; counts that open the posts they count

### Added (1.10p6)

- People by role, in tabs, with invitations in a table of their own, sent again or revoked from their menu
- Changing a person's role in a dialog; your own row can't be changed, and says why

### Added (1.10p5)

- Posts and Pages: a Preview row action, a Category filter, the In review and Scheduled tabs even at zero, buttons in the bulk bar, a bulk delete that names each item, and each item's state after its title

### Changed (1.10p5)

- "Delete for good" is "Delete permanently" everywhere, and the trash's "Keep trash for" hint says so

### Added (1.10p4)

- Site › Themes: each installed theme with its screenshot and its state, previewed through a draft before it's activated, its settings and menu places, and the regions it places

### Changed (1.10p4)

- Settings › Design is Site › Themes; its old address sends you there

### Changed (1.10p3)

- Trash retention is in Settings › Writing; sign-in rules in Settings › People; Posts per page and the home page in Settings › Reading; the brand colour, with its contrast, in Settings › General; Settings › Media lists the image widths. The old addresses send you on

### Changed (1.10p2)

- Categories and Tags sit under Posts, and Users is People
- Settings is a grouped side menu with "Find a setting"
- The command palette has a Recent group, Settings' pages and an icon on every row

### Changed (1.10p1)

- The shell: the account menu at the top right, "Search or jump to…" on the left, Collapse menu at the sidebar's foot, View site, and the letter mark with the site's name and Teme's version
- The starter kit's leftovers are gone: its account layout, its Light/Dark/System control and its words

### Added (1.10h)

- "Suggest metadata", in the assistant and at the head of Search and social: an SEO title, a meta description, an excerpt, a social title and a social description, each proposed under its own field with Use, and Use all; nothing is replaced until it's used

### Added (1.10g)

- "Suggest alt text" in a library image's details, from the image itself, its title and caption, in the site's language; Use puts it in the field, and the record keeps the old and the new alt text so an administrator can put the old one back

### Added (1.10f)

- Rewrite in the selection menu, with seven choices: Improve, Shorter, Longer, Simpler, Fix spelling and grammar, More formal and More casual, for text within one paragraph, heading or list item

### Added (1.10e)

- Settings › AI: each service's key, set here or by the server, with Check key; a model for each task and an optional fallback, offering only the models that can do the task; the hourly limit and the monthly budget beside this month's spend; a notice when the server switches AI off

### Added (1.10d)

- Tools › AI activity, for administrators: one row a request, with who asked, the task, the item, the outcome, the model and its cost; filters by person, task and month; the month's spend against the budget; failures in plain words

### Added (1.10c)

- The assistant, beside the editor (Ctrl/⌘ J): what will be sent before anything runs, "Working…" with Cancel, the suggestion with removed words struck and new ones marked, Use as one change Undo takes back, and Discard
- Every AI request waits in the queue carrying IDs, never the text; one fallback model when the first can't answer; one plain sentence for each way a request can fail
- Use saves a revision marked as the assistant's, refused when the paragraph changed after the asking; History links it to its request

### Added (1.10b)

- Anthropic, OpenAI, DeepSeek and OpenRouter, through `laravel/ai`; each key kept encrypted, or given by the server (`TEME_AI_ANTHROPIC_KEY` and the others)
- A list of models with their prices, updated each release, and "Another model" with prices an administrator types; costs in US dollars
- An hourly limit for each person (60 by default) and an optional monthly budget

### Added (1.10a)

- One contract for AI services and tasks, each registered by its part; the `ai.use`, `settings.ai.manage` and `ai-activity.view` permissions
- A record of every AI request, its figures only, never its prompt or its answer, kept 12 months
- `TEME_AI=off`, which switches AI off whatever the settings say

### Fixed (since beta.9)

- The export's join is fixed (issue 76)
- The editor keeps the space beside marked text when it saves (issue 78)
- Links without a scheme, or copied from another editor, are repaired (issue 2)
- A level-1 heading, a foreign heading ID or a NaN list start is repaired, not refused (issue 3)
- Links to this site's own address are stored by ID or path (issue 7)
- A pasted h1 becomes an h2, and an h5 or h6 an h4 (issue 10)
- An unpublished region is no longer drawn (issue 43)
- Search hides an item dated ahead until its time comes (issue 44)
- A Valkey that drops packets costs a missed page one connect timeout, not three (issue 52)
- A comment's created_at and updated_at are required (issue 56)
- Three lists give the first page for a before link that can't be decoded (issue 71)
- league/commonmark is 2.10.3, with two security advisories fixed (issue 79)
- A refused settings save never flashes a typed secret into the session (issue 80)
- Five Browser tests wait for what they assert (issue 83)
- An edit to a category or tag keeps the parent and description it doesn't send (issue 84)
- A third item with the same non-English slug gets the next number instead of a database error (issue 85)
- A long non-English slug, title or file name is cut to whole characters (issue 86)
- The benchmark's smoke test keeps its page cache to itself in the parallel gate (issue 106)
- A menu item typed as this site's own address is stored as the home page, the article or the category it names, or a path (issue 31)
- The menu editor's Add an item panel offers the home page (issue 45)
- The Comments screen's row menu says Move to trash, as every screen does (issue 89)
- The content list's review filter chip has a 24-pixel remove button (issue 99)

## [0.1.0-beta.9] — 2026-10-10

Slice 1.9: search engines and sharing. Twelve parts: **the head's foundation** (1.9a), typed head entries any part registers, one structured-data graph, and Settings › Search and social; **the head** (1.9b, 1.9b′), titles from templates, descriptions, robots directives, canonicals and social cards with their images; **redirects and the 404 log** (1.9c, 1.9c′), counted without a write on a reader's request; **feeds** (1.9d); **site code** (1.9e); **sitemaps and robots.txt** (1.9f); **structured data** (1.9g), each type's and item's kind of page, and a post's primary category; **the Tools screens** (1.9h), the page cache and redirects; **Search and social's screen** (1.9i); **who publishes the site** (1.9j); **the editor's Search and social** (1.9k), with core's checks and a confirmation before a first publication; and **the proof** (1.9l), the benchmark at 100,000 redirects and a full 404 log, and the Rich Results Test by hand.

### Added (1.9l)

- The scale benchmark seeds 100,000 redirects and a 404 log of 100,000 addresses, and measures a redirect found among them, a flood of addresses that don't exist, the minute's run that writes a flood into the log, the log's screen and Tools › Redirects at that size, the sitemap index and its deepest page of posts, and an article whose head takes every fallback
- The six kinds of page the Rich Results Test is run on before a release are drawn from fixed fixtures and kept as HTML to paste into it

### Fixed (1.9l)

- The 404 log's later pages open as fast as its first, however full it is
- Searching Tools › Redirects finds a word in 100,000 redirects without reading them all
- Tools › Redirects opens each page of its list without reading every address the site has

### Added (1.9k)

- The editor's Search and social section: the SEO title and description, counted in characters and in about the width search results show; hiding the item from search engines; its canonical, itself, another item or an address on another site; its social title, description and image; and its search result and social card previewed as the page will make them
- Core's checks, plain facts such as a missing description or a title too long for results, in one list: in the section, in the rail's Checks, and in a confirmation before an item first goes live
- A closed Advanced fold with what the item is, its kind of page and article, and its snippet controls
- The Categories box offers the primary category once two are ticked, and says what it changes

### Added (1.9j)

- Search and social's section "Who publishes the site": nobody in particular, an organization of one of six kinds, a local business of one of six with its address, phone, place on the map, price range and opening hours, or a person chosen from the site's users; with another name, a logo, profile links and the organization that owns it
- Every page's structured data names that publisher, as the site's and every article's
- Each content type's kind of page and article can be changed for the whole site
- Administrators are warned when the person who represents the site no longer has an account; until then the site is represented by nobody in particular

### Added (1.9i)

- Settings › Search and social is a screen of its own, its sections in order, with an example under every title template
- The site's default social image, its verification tags and the 404 log's size and ignore list are settings
- Two setting types for any settings group: an image from the media library, and a list of names and values
- Administrators are warned on Home while search engines are discouraged, and on the screen when the copy they're on isn't the live site

### Added (1.9h)

- A Tools section, listing the tools each person may open
- Tools › Page cache: administrators see how the page cache is set up, and clear it
- Tools › Redirects: editors and administrators list, search, add, change, switch on or off, delete, import and export redirects, and work through the 404 log beside them, making a redirect or a 410 from any of its addresses
- Just after a published item is trashed, its message offers a redirect from the address it had

### Added (1.9g)

- Every public page carries one structured-data graph built from its own data: the site, the page and what it is about (a post's blog posting, an archive's collection, an author's profile, a search's results), its main image with its credit, and, where the theme draws one, its breadcrumb trail
- A part of the graph missing what Google requires is left out, with a reason an editor can read; plugins add to the graph and change it through one filter
- Each content type, and each item within its type's choices, says what kind of page and article it is
- A post's primary category sets its address, its section label and its trail

### Added (1.9f)

- Teme writes `/robots.txt`: crawlers kept out of `/admin/` and `/_teme/`, an administrator's extra lines checked line by line, the sitemap's address, and, at one switch, AI training crawlers asked to stay away
- `/sitemap.xml` indexes the home page, each public content type, each public taxonomy and the authors, in pages of at most 2,000 addresses, listing exactly what each page's head lets search engines list, with when each last changed and its images; a small stylesheet shows any of them as a table
- WordPress's and Yoast's sitemap addresses send readers on; while the site discourages search engines, every sitemap answers "not found" and robots.txt names none

### Changed (1.9f)

- `public/robots.txt` is gone: Teme answers `/robots.txt` itself

### Added (1.9e)

- Settings › Site code: administrators add named pieces of code to the head, the start or the end of every public page, each switched on or off; each save asks for the password again, and each change goes to the security log with its before and after, listed on the screen
- `TEME_DISALLOW_SITE_CODE` keeps site code off and the screen read-only, for hosts that forbid it

### Added (1.9d)

- RSS feeds at `/feed/` and at a category's, tag's or author's address followed by `/feed/`, every WordPress spelling of them answered as subscribers need: the newest 1 to 100 items, 10 by default, in full or as excerpts, with the featured image and every card in a form feed readers show
- Every public page links the feeds that apply to it, and Search and social has a *Feeds* section
- An item's comment feed answers 410: Teme has none

### Added (1.9c′)

- Each redirect counts how often it sends readers on, and every address nothing answered goes in the 404 log, one row an address, never with an IP address or a browser, the least recently seen making room when it is full; neither writes to the database while a reader waits
- Redirects are imported from a CSV file of up to 5,000 lines, each line checked as one added by hand, and exported as CSV or as rules for nginx

### Added (1.9c)

- Redirects from an address the site no longer has to an address, an item or a media file, or answering 410 or 451: exact, or with placeholders such as `[slug]`; checked for chains and loops when saved, and never answering in place of a live page
- While a redirect's item or file isn't there, its address answers "not found", and the redirect waits for it

### Added (1.9b′)

- An image used as a featured or social image gets a 1200×630 social card and three 1,200-pixel crops the first time it is used so, made in the background; `teme:media:regenerate` makes them for images already featured

### Added (1.9b)

- Every public page's title comes from a template with Teme's own tokens, and its head carries its description, its robots directives, its canonical, `prev` and `next`, and its Open Graph and social card
- Every item has the fields behind them: its SEO title and description, hiding it from search engines, its canonical, and its social title, description and image
- Search and social's first section, "Titles, and what search engines may list"

### Added (1.9a)

- Settings › Search and social, built from the sections each part registers, and its first switch, *Discourage search engines*
- Every public page's head is drawn from typed entries that core, themes and plugins register, with one structured-data graph and three places for code the whole site carries
- Every response outside production says `X-Robots-Tag: noindex, nofollow`
- The page cache stores the XML and plain text a route marks cacheable
- `feed`, `sitemap.xml` and `robots.txt` are addresses no item can take

## [0.1.0-beta.8] — 2026-10-08

Slice 1.8: comments. Eight parts: **storage, submission and moderation** (1.8a), one row a comment with its item's counts, each item Open, Closed or Hidden, and a moderator judging each arrival; **the thread and the form** (1.8b, 1.8b′), threads paged by conversation, each comment's own address, and core's form and script, working without JavaScript; **the Comments screen** (1.8c, 1.8c′, 1.8c″), moderation by view, item and keyboard, Quick edit, the inline reply, Empty spam and Empty trash, the menu badge, and the thread's Edit link; **Settings › Discussion and the emails** (1.8d), the comments switch, the moderators' and authors' emails with their opt-outs, and commenters' addresses erased after 60 days; and **one item's Discussion and the proof** (1.8d′), the editor's row, Quick and Bulk edit, and the benchmark at 40,000 comments.

### Added (1.8d′)

- The editor's Publish panel has a Discussion row: Open, Closed or Hidden, with what each means to readers and when new comments stop; whoever may publish the item changes it, and the change takes effect at once
- Quick edit sets an item's Discussion, and Bulk edit sets it for many items at once beside Status, reporting each item it couldn't change and why
- The scale benchmark seeds 40,000 comments and measures the long thread, the Comments screen, Empty spam, the trash purge and the erasure of commenters' addresses; its report names the indexes each scenario's plans read

### Changed (1.8d′)

- Changing an item's Discussion never changes when it was last updated
- Erasing commenters' addresses reads an index of the comments that still keep one, so the daily run never reads every comment

### Added (1.8d)

- Settings › Discussion: comments switched on or off for the whole site at the top, by administrators, and every Discussion setting below, in five groups; switched off, the page keeps the settings and shows the switch alone
- Whoever looks after a post or page's comments is emailed when a comment waits for approval, and the author when a comment on their post or page is approved; neither email carries an IP address, a browser or an email address, and nothing in a comment can become a link in it
- Each person can turn either email off in Account › Preferences, under Notifications
- Commenters' IP addresses and browsers are erased 60 days after they arrive, or as many as Settings › Discussion says, and a comment's details say when

### Added (1.8c″)

- Whoever looks after an item's comments sees "Edit" on each comment in its public thread, opening the comment's details on the Comments screen; it is never on a waiting comment, a tombstone or a ping
- The default theme draws a place for it on every comment that isn't waiting, hidden while empty; a theme without that place gets Edit beside Reply
- A closed thread that has comments now carries core's script, so Edit reaches it
- After a comment is posted at once, the thread's "No comments yet" line goes and its heading counts the new comment; a comment that waits changes neither

### Added (1.8c′)

- Quick edit on the Comments screen corrects a comment's name, email address, website and words, and keeps an imported comment's formatting unless its words change
- A reply written from the Comments screen approves the comment it answers, and records no IP address or browser
- Empty spam and Empty trash delete what the list showed when it was opened, narrowed by its item and search, and comments left in the trash past "Keep trash for" are deleted permanently each day
- The Comments screen's keys, J, K, X, A, U, S, T, R and Q, act on the row that has focus

### Added (1.8c)

- A Comments screen for whoever looks after comments: views with counts, a search over the words, names, email addresses and websites, and the list narrowed to one post or page; authors see the comments on their own posts and pages, and only editors and administrators see IP addresses
- Comments are approved, unapproved, marked as spam, trashed and restored one at a time or in bulk, each with Undo, and deleted permanently after a confirmation that says which keep a place in their thread
- A comment's details and the moderator's judgement open in a drawer, from the list or from the comment's own address
- The menu counts the comments waiting, Home shows the same figure, and Posts and Pages have a Comments column

### Added (1.8b′)

- With JavaScript, the comment form posts without leaving the page, says what happened in its status region, and puts the comment in the thread; errors come back in the form, the words kept
- Reply moves the one form under the comment answered; Cancel or Escape brings it back, and Ctrl or Cmd with Enter posts
- A reader's own comments that wait show to them alone, found by a random key their browser keeps, never by their email address; a comment judged spam reads the same
- The form saves a reader's name, email address and website in their browser when they tick the box, and shows a signed-in person the name they comment under

### Added (1.8b)

- Readers see an item's comments under it, oldest first, fifty conversations a page, with later pages at `…/comments/page/2/`: replies indented three steps on a phone and four on a wider screen, then marked "In reply to", tombstones where a comment was removed, WordPress's pingbacks on one line, and the story's author marked "Author"
- Readers comment with no JavaScript: a name, an email address that's never shown, and, while the site asks, a website; each outcome answers with a page of its own that keeps what they wrote, and a comment judged spam reads as one awaiting moderation
- Each comment has its own address, `/_teme/comment/{id}`, which finds its page; Reply opens a page of its own
- The page cache sets a thread's pages aside when a comment arrives, and removes the page showing one taken down
- Settings: "Comments per page" and "Ask guests for their website", which Settings › Discussion will show (1.8d)

### Added (1.8a)

- Comments are stored, with their threads, and each post and page is open, closed or hidden for them: posts start open and pages closed, as Settings › Discussion will let you change (1.8d). Nothing shows on the site yet (1.8b)
- A comment is checked before it's kept: five in ten minutes from one address, a hold list and a block list, links, and a first comment from a new browser waits for approval, while whoever looks after the item's comments is approved at once
- Moderators approve, hold, mark as spam, trash, restore and delete comments for good; a deleted comment with replies leaves "This comment was removed" in its place
- `php artisan teme:counts:rebuild` checks and fixes each item's comment counts too

## [0.1.0-beta.7] — 2026-09-30

Slice 1.7: the page cache. Five parts: **the cache core** (1.7a), a public page answered from a stored copy before anything else runs; **dependencies and invalidation** (1.7b), exactly the pages a change shows removed after it commits; **stampedes, staleness and the session endpoint** (1.7c), one request drawing a page while the others get a stale copy, lives capped by the clock, and the "Edit post" link; **scale-out** (1.7d, 1.7d′, 1.7d″), the Redis store, Cloudflare purged by tag after warming, and the static-file driver; and **proof** (1.7e), #30's fix, the singleton rule and the benchmark with the cache.

### Added (1.7a)

- A full-page cache for readers who aren't signed in, off until 1.7b (`PAGE_CACHE_ENABLED=true` turns it on): a public page is answered from a stored copy before anything else runs, and `X-Teme-Cache` says whether it was a hit, a miss or passed by, and why
- Signed-in people carry a `teme_auth` marker, set at sign-in and cleared at sign-out, and always get pages drawn afresh
- `php artisan teme:cache:clear` removes every stored page; `teme:cache:prune`, run every minute, removes expired ones

### Changed (1.7a)

- With the page cache on, a stored page stays available while the site is in maintenance mode

### Added (1.7b)

- The page cache knows what each page shows: the article, its author, terms and images, the lists it's in, and the menus, regions, settings and design around it. Publishing, unpublishing, trashing or editing any of them removes exactly the pages that showed it, once the change is saved
- A page drawn while something it shows changed is never stored
- `php artisan teme:cache:purge` removes stored pages by tag, or every page at an address with `--url=/about/`
- Administrators see a Status banner when the queue worker, the scheduler or another server can't reach the page cache's folder

### Changed (1.7b)

- The page cache is on by default, except on a developer's machine (`APP_ENV=local`), so theme changes show at once there; `PAGE_CACHE_ENABLED` decides whatever the environment. A page still lives a minute at most

### Added (1.7c)

- Editors who are signed in see an "Edit post" or "Edit page" link on the site, at the bottom corner of the article or page they may edit. Readers see nothing, and every reader still shares the same stored page
- When a post is published, the lists it joins are kept and shown for the moment it takes to draw them again, rather than drawn by every reader at once
- When many readers ask for a page that isn't stored, one request draws it while the others wait a moment for it
- An item given a published date in the future appears on time, and the year in the footer changes at midnight on New Year's Eve, on the site's clock

### Changed (1.7c)

- A stored page lives an hour, not a minute (`PAGE_CACHE_LIFETIME`); a search's page ten minutes. A CDN or proxy in front is still told to keep a page a minute at most
- While the page cache is switched off, `teme:cache:prune` empties it, so switching it on again starts afresh

### Added (1.7d)

- Several servers can share one page cache: with `PAGE_CACHE_DRIVER=redis`, pages are kept in Valkey and found by what they show, and each page's lock sits beside it, so one server draws a page while the others wait or are given its stale copy. It needs the phpredis extension
- `docker compose up -d valkey_test` starts the Valkey the test suite uses; CI runs one too

### Changed (1.7d)

- A page drawn while something it shows changes is never stored, however far apart the clocks of the servers involved: purges are ordered by number, not by time

### Added (1.7d′)

- With Cloudflare in front of the site (`PAGE_CACHE_CDN=cloudflare`, its zone ID, and an API token that may only purge), each page tells Cloudflare what it shows and how long it may keep it, and every change is purged there too, gathered on the queue within the plan's rate
- After a change, the pages it touched are drawn again on the queue before the CDN is purged, so the first reader finds them stored (`PAGE_CACHE_WARM=false` turns it off)
- `php artisan teme:cache:warm` draws and stores the home page, every archive and the newest items, for after a deploy
- Administrators see a Status banner when the CDN refuses the page cache's purges

### Changed (1.7d′)

- The page cache keeps its pages in `storage/page-cache`, out of `storage/framework`, so a container's own tmpfs never hides them from the queue worker and the scheduler

### Added (1.7d″)

- An optional static-file driver (`PAGE_CACHE_DRIVER=static`): nginx or Caddy serves each stored page to readers who aren't signed in as a plain file, with no PHP at all. The settings for both are in `docker/`, and `php artisan teme:cache:check-static` asks the web server whether it follows them
- A page's file goes the moment a change removes the page, and two minutes before its life ends
- With Cloudflare in front, a page the web server served as a file is purged by its address

### Added (1.7e)

- The scale benchmark measures the page cache at a million articles: hits, misses, stale answers and waits on the file and Redis stores, changes with a CDN, with warming and with the static-file driver, and a budget for a hit (10 ms)

### Changed (1.7e)

- Code of Teme's keeps nothing one request or job learns in anything shared by the whole process: the people a scheduler pass or a Bulk Edit batch acts as are forgotten with the job or request, whatever a caller forgets

### Fixed (issue 30)

- A listing page, the front page and an article's related posts read their authors' addresses and their cards' images once, however many cards they show

## [0.1.0-beta.6] — 2026-09-27

Slice 1.6: the public site, the first release that publishes one. Eight parts: **addresses** (1.6a), every item, term and author at an address of the site's choosing, with old ones redirecting; **the theme engine** (1.6b), themes as packages with templates chosen by rule; **the page** (1.6c), the document shell and the view models themes draw; **navigation** (1.6d), menus placed in a theme's places; **regions** (1.6e), the site's own content in a theme's places; **Settings › Design** (1.6f), the theme, its settings and the accent, previewed before publishing; **the default theme** (1.6g), reading-first and needing no JavaScript; and **search** (1.6h), with an automated accessibility check of every template and the public site measured at a million articles.

### Added (1.6a)

- Every published post, page, category, tag and author has a public address, set in Settings › Addresses: WordPress's Permalinks presets or a pattern of your own from `{slug}`, `{year}`, `{month}`, `{day}`, `{id}`, `{category}` and `{author}`, a base for each taxonomy and for authors, and whether the home page shows the latest posts or a page you choose, with another page listing the posts
- Every earlier address keeps answering with a permanent redirect to the current one, keeping its query string, after a new slug, a new category or a change of settings
- The public site answers every address: posts and pages, category, tag and author listings, year, month and day archives, their later pages, and a "not found" page in place for anything else
- An address written another way — in capitals, without its trailing slash, with doubled slashes — redirects to its one true form instead of failing
- A change that would put two things at one address is refused, naming both, whether it comes from a slug, a term or the settings
- Changing the address settings moves every address in the background, with its progress on the screen
- *View on site* in the editor, and links between articles that follow an article to its current address
- Slugs may contain letters and numbers from any language, so an imported site keeps its addresses (I-397)

### Changed (1.6a)

- Public pages set no cookies
- When the home page is a page, that page's own address redirects to the site's address, so the home page has one address

### Added (1.6b)

- The public site is drawn by a theme: a Composer package with a `teme-theme.json` manifest, templates and its own built assets. Teme's default theme is one such package, a plain skeleton until 1.6g
- A theme with a mistake in its manifest, a template it declares but lacks, or a composer that asks for more than it may, is set aside with its errors in plain words, and the site keeps working on core's own plain pages
- A banner across the top of the admin tells administrators when the site's theme can't be used, and why, until it is fixed
- Editors choose a page's template, such as Full width, from those the active theme offers; the choice travels with revisions, and a template a later theme lacks is kept and marked, while the page uses the theme's default
- Outside production, each public page names the template that drew it, the ones tried before it and the composers that added to it; `php artisan teme:theme:resolve` explains any address without drawing it, and `php artisan teme:theme:check` checks a theme and measures its assets
- A public page's error is drawn by the theme's error template, or core's plain one when the theme's fails

### Changed (1.6b)

- `composer/semver` is a production dependency, now at 3.5 (I-445)

### Added (1.6c)

- A site language, set in Settings › General: it is the language browsers and screen readers are told, the language dates are written in, and how search matches words. Changing it rebuilds search in the background (I-435)
- Posts can be pinned: the newest pinned post leads the latest posts, with up to three more beside it, ahead of the feed
- Each article's page shows its reading time, a written standfirst, its section and tags, its authors, when it was published and, a day or more later, when it was updated
- Related posts under each article, found through the terms it shares with them, rarest first, each saying why it is related; an article that shares nothing shows none rather than the latest posts
- An author's bio, written on their Profile, shows on their author page and under their articles
- Every image on the public site is drawn one way: sized for the theme's layout, with its dimensions, its focal point, and exactly one image loading first on an article and on the first page of the latest posts
- Core writes each public page's document: its title, its language, a skip link to the content, the theme's colours and preloaded font, and prerendering of the next page a reader is likely to open
- Card styles load only on pages that have those cards, and a theme can replace them with its own
- A preview link shows the article exactly as it will look published, through the theme, marked as a preview and never listed by search engines

### Changed (1.6c)

- Theme discovery reads Composer's compiled package list, so it no longer decodes `installed.json` on every request (B-226)
- Administrators of existing sites receive the two permissions added since their site was set up, for Settings › Addresses and Settings › Design, through a migration that only adds (I-449)

### Fixed (#1, tables)

- An article with a table can be saved again, a table inserted from the toolbar included. A cell's alignment is kept and drawn on the site as in the editor, and a pasted table keeps its merged cells, up to the 1,000 columns and 65,534 rows a browser allows
- A test built from the editor's own schema now fails the build whenever the editor can make something the site would refuse to save; what it still finds is tracked as issues #2 to #4

### Added (1.6d)

- Content › Navigation: editors and administrators build menus as trees of up to three levels, pointing at pages, posts, categories, tags, the home page or any web address, moved with buttons or the keyboard
- A theme declares places for menus, such as a header and a footer, and each menu's screen chooses which places show it
- The public site draws each chosen menu as a labelled landmark, with the page being shown marked for screen readers; an item whose page isn't published, or is in the trash, is left out, and a menu item always follows its page to its current address
- A place with no menu says so while the site is being built, shows nothing to visitors, and is named in the admin's Status banner until it has one
- Existing sites give editors and administrators the new navigation permission through a migration that only adds (I-449)

### Added (1.6e)

- Content › Regions: a theme's places for the site's own content, such as a box after each article, filled by editors and administrators with the same editor as posts, and published with revisions like everything else
- A region takes only the cards its theme allows, and no more blocks than it says, when saved, when autosaved and again when published, so a theme update that narrows a region is noticed before anything is published
- The editor opens a region without the title, address, sharing and article settings a region doesn't have, and offers only the region's cards
- The public site draws each published region where the theme places it, with its cards' styles; a region never has a page of its own, never appears in lists or as a link target, and its content is kept when the theme changes
- Existing sites give editors and administrators the new regions permission through a migration that only adds (I-449)

### Added (1.6f)

- Settings › Design: one screen for the theme, the site's accent colour, the theme's own settings in four sections — Site, Latest posts, Content and Archive — and the menu in each of the theme's places
- Themes declare their own settings in their manifest, with options that hide when they don't apply; a setting's value is kept while it's hidden
- An accent colour that people couldn't read against the site's background, in any colour scheme it shows, or with text on it, is refused, saying by how much; the screen shows the contrast as you choose
- Every change is kept as a draft, saved as you make it, and reaches readers only when you publish; Discard drops it, and every published change appears in the settings history
- Preview opens each section's page on the real site with the draft shown, through a link that expires within the hour and is never cached or indexed; a theme switch can be previewed too
- A menu chosen on Content › Navigation while a draft waits keeps its place, unless the draft changed that same place
- Themes show a screenshot on the screen, and can name their colour scheme and whether articles lead with their featured image

### Added (1.6g)

- Teme's default theme: a reading-first theme for a publication, with a lead story and pinned posts, a list or grid feed, articles set for long reading, and archives titled by what they list; it needs no JavaScript to read, navigate, search or page through the site
- A dark scheme that follows the reader's system, or that the owner chooses; the site's accent colour is checked against the light background, and the dark scheme takes a lighter version of it, worked out automatically (I-457)
- The owner changes the header's layout and colour, the latest posts' header and feed, the featured image's width, the author box, related posts, reading time and the archive header, and previews each before publishing
- Every page carries a skip link that stays hidden until it's needed, whatever the theme
- Every template the theme draws is checked for one main area, one heading at the top, headings in order, labelled menus and described images

### Changed (1.6g)

- Settings › Design shows the accent on both colour schemes, and no longer refuses an accent that reads well on the light background but not on the dark one

### Added (1.6h)

- Readers search the site's published posts and pages at `/?s=`, WordPress's own address, with each match highlighted in a short snippet, the newest 1,000 matches ranked by relevance, and pages that keep the search, so a search costs the same however large the site grows
- Search understands what readers type: "an exact phrase", -a word to leave out, and or
- Search pages are left out of search engines' indexes, and one reader may search thirty times a minute
- A theme without its own search page shows searches with its archive template
- Every default-theme template passes an automated accessibility check in a real browser, in the light and the dark scheme, and two editors working on one article are checked side by side; both run before every release and on every change in CI

### Changed (1.6h)

- A callout card is a note, not an aside, so a callout in an article no longer counts as a separate region of the page for screen readers
- The scheduler and Bulk Edit read each person they act for once, with their roles and permissions, instead of once per item
- Links to search results and other addresses with a query string are no longer prerendered as a reader heads for them, so they don't use up the reader's searches
- Public pages stay quick on large sites: listings find each item's address through its index, the front page finds pinned posts in their own index, an author's pages and a year's pages no longer count or sort everything they hold, and related posts ask one query whatever the article's number of tags

## [0.1.0-alpha.5] — 2026-09-25

### Added (1.5·0)

- Content types and taxonomies are declared in two registries: posts and pages, categories and tags are entries, and a later type gets its rules, permissions, built-in fields and admin screens from its declaration
- Each term's counts are kept per content type as well as in total
- Two content types can each have a field with the same handle

### Changed (1.5·0)

- Pages have no categories or tags, as in WordPress (I-417): the Pages screen shows no term pickers, columns or bulk term actions, and existing page–term links were removed
- An item can no longer be changed through another type's address, and a bulk action skips an item of another type, saying why

### Changed (1.5a)

- The admin is built to one design system: an achromatic palette, a single accent used only for the primary action and keyboard focus, and panels that are regions divided by a rule rather than floating cards
- One button, one input, one select, one table, one tab strip and one pager, shared by every screen, at a density meant for working rather than for browsing
- Every list has an empty state, a way back through its pages, and a labelled actions menu on each row
- Anything that cannot be undone now asks first; moving to the trash still does not, because it can be undone
- Errors are tied to their fields for screen readers, and every control has a label that names it
- Dark mode is a designed palette rather than an inversion: surfaces are visible, and nothing is drawn in a colour that cannot be read

### Added (1.5b)

- Cards are declared once: an image, gallery, embed, callout, code or button card carries its own attributes, HTML, search text and references
- Every saved document is checked against the schema on the server, and anything unknown is refused rather than quietly dropped
- Articles render on the server from their stored JSON, with internal links resolved to today's addresses and embeds shown in a sandboxed frame
- Each revision records its plain text and word count; search covers article text, not only titles
- Media used inside articles, and links between articles, are recorded and kept up to date

### Added (1.5c)

- The editor: write an article with every control on a visible toolbar, insert images, galleries, embeds, callouts, code and buttons, and see each one as it will appear
- Work is saved as you type, kept separately for each person, and gathered into readable revisions at checkpoints rather than on every keystroke
- When someone else is editing the same article you are told while you write, and if they save first you are shown what happened and given your text — never silently overwritten
- Internal links store the article, not its address, so moving the site does not break them
- A focus mode hides the chrome when you want to write

### Deploy (1.5c)

- After deploying, the operator runs `php artisan teme:content:rebuild-derivations` once on each site, so older revisions get their plain text and word count and published items their search text (`--check` counts what is missing first)

### Added (1.5d)

- Every version of an article is listed with who changed it and by how much, and any two can be compared side by side
- Restoring an older version adds a new one rather than erasing what came after, and publishes nothing until you say so
- An unpublished article can be shown to someone without an account through a link that expires after two days, can be revoked at any time, and opens nothing else
- The writer can see which preview links exist and whether they have been opened
- A title in the Posts and Pages lists opens the editor, and Add new opens the new draft there
- Text pasted from Word or Google Docs arrives without their formatting clutter, and a YouTube, Vimeo or Spotify address pasted on an empty line becomes an embed

### Added (1.5e)

- Schedule an article to appear at a chosen time, or prepare an update to a live article that lands at a chosen time without changing what readers see until then
- Scheduled publications survive a restart and a missed window: if the site was down when the time came, the article still publishes and the record says it was late
- A writer without permission to publish can submit work for review; an editor approves exactly the version that was submitted, or returns it with a reason the writer sees
- Times always say which zone they mean
- The editor's checks also warn when an article has no featured image, and name any link that leads to a deleted or unpublished article; neither stops you publishing
- Comparing two versions also lists the fields and categories that changed, so a reviewer sees a new SEO title or a moved category

### Added (1.5f)

- A command palette on ⌘K that finds an article by a word in its text, goes to any screen, and runs the common actions
- Each person keeps their own editor and list preferences, which follow them between machines and change nothing for anyone else

### Added (1.5g)

- A quick draft box and a getting-started checklist for a new site on the Home screen
- A Home screen that starts with your own work — waiting for your review, returned to you, in review, your drafts, scheduled, and what you edited last — and hides anything with nothing in it

### Added (1.5h)

- Sort Posts and Pages by title, author or date from the column headers
- Screen options: each person chooses the columns and how many rows the lists show
- A month filter, and Bulk Edit for each taxonomy's terms (categories and tags on Posts), author and status
- Each person can hide, reorder and pin their own menu entries

### Changed (1.5h)

- The command palette finds articles by their title, closest match first, and its **Search in text →** opens the list's search of the published text, which stays fast at any size

## [0.1.0-alpha.4] — 2026-09-22

### Changed (1.3e)

- The internal domain code moved from `App\Cms` to `App\Domain`; nothing else changed

### Added (1.4a)

- Files are checked by their content, not their name, and stored under keys that never collide; image originals are kept private
- Images get WebP copies at six widths and a square thumbnail, made on the queue so no upload or reader waits
- Media details — title, alt text, caption, credit and focal point — and replacing a file while keeping every use of it
- Media trash, restore and delete for good, with the daily purge; exact counts by kind
- Settings › Media: the largest upload and the largest image
- `php artisan teme:media:add` and `php artisan teme:media:regenerate`

### Added (1.4b)

- A featured image for posts and pages, chosen from quick edit with a searchable media picker, with alt text for that one use (never a decorative mark, I-237)
- Teme records where every media item is used, in drafts and on the live site, and keeps the counts exact; `php artisan teme:media:reindex-usages` re-derives the record
- Publishing names any image that has no alt text; it never blocks

### Added (1.4c)

- The Media screen: grid or list, tabs by kind with exact counts, search across file names, titles and alt text, filters for your own, unused and missing-alt-text files, and paging that stays fast at any size
- Uploads of many files at once, each with its own progress, error and retry, and a choice when a file is already in the library
- A drawer to describe a file, set its focal point, see where it is used, replace it, download the original, and move it to the trash — told first if a live page shows it

### Added (1.4d)

- The scale benchmark covers a million media items: the library's tabs, filters, search and deep pages, the picker, and where an item is used
- Every content tab's sort is now checked for walking its index in order, as the content-management design promises

## [0.1.0-alpha.3] — Slice 1.3: Content management

### Added (1.3a)

- Content can be reverted to a draft, moved to the trash, restored exactly as it was, and deleted for good
- Trashing frees an item's address for new content; restoring into a taken address adds a number and says so
- Exact counts per status and per author, kept up to date by every change; `php artisan teme:counts:rebuild` checks them
- Settings › Content: how long the trash is kept (30 days by default), with a daily purge

### Added (1.3b)

- Categories — nested — and tags, with screens to add, rename and delete them
- A post's categories and tags are saved with each version of it: editing them on a published post changes nothing live until the update is published, and restoring an old version restores them too
- Each category and tag shows how many published items use it, kept up to date by every change

### Added (1.3c)

- Posts and Pages screens: status tabs with exact counts, filters by author and date, title search, and Newer/Older paging that stays fast at any size
- Quick edit — title, address, author, categories, tags and published date — which publishes the change when nothing else is waiting, and otherwise keeps it in the draft
- Row actions and bulk actions on up to 100 selected items, each checked on its own, with anything skipped listed and explained
- Start a new draft from its title
- Titles and category and tag names sort in the same order on every database, whatever its operating system

### Added (1.3d)

- The field registry: SEO title, meta description, excerpt, canonical URL and "hide from search engines" on every post and page, stored under keys that never change
- `php artisan teme:docs:fields` generates `docs/reference/fields.md`
- The scale benchmark: `php artisan teme:bench:seed` and `teme:bench:run` prove the admin stays within its time budgets at a million items; the first result is recorded in `docs/benchmarks/`. The first million-item benchmark ran on a busy development machine; its timings are provisional until a run on a quiet host.
- Category and tag filters stay fast on large sites: each category and tag now also counts the live items it is on, and the list uses that to choose how to search

### Changed (1.3d)

- Category names in the Categories screen and pickers are found by a direct lookup rather than a scan of every category

### Changed (1.2e)

- Every class in `app/` now says what it is for, and a test keeps it that way; comments that cite a document are checked to point at one that exists
- Settings pages link to every settings group you may manage
- Account pages read sign-in security status through a query class
- CI runs on the Node version pinned in `.nvmrc`

## [0.1.0-alpha.2] — Slice 1.2: Admin shell

### Added (1.2a)

- The admin at `/admin`, on Laravel's React starter kit: sign-in, password reset, email verification and optional two-factor sign-in, on TypeScript 7
- Account pages — Profile, Security, Preferences — where every change goes through an Operation (`UpdateProfile`, `ChangePassword`, `ResetPassword`)
- `CurrentUserData`: the browser receives only chosen fields of the signed-in user, never the model
- The admin shell: sidebar, skip link, drawer below 1024 px, the interface palette
- CI on PostgreSQL 18

### Added (1.2b)

- The settings registry: settings are declared once in code, stored one row per group as typed JSONB, and changed only through `UpdateSettings`
- Settings › General — site title, tagline, administration email and time zone — generated from the registry
- Every settings change is recorded: who, what, before and after (secrets by name only)
- Shared form field components, which content fields will reuse
- `php artisan teme:docs:settings` generates `docs/reference/settings.md`

### Added (1.2c)

- Passwords are hashed with Argon2id; older bcrypt hashes still verify
- Password rules come from Settings › Security: a minimum length (15 by default), and new passwords are checked against known breaches without sending them
- Sign-in and password reset never reveal whether an account exists
- Sign-in limits that strangers cannot use to lock someone out: a browser that has signed in before is not held back by failures elsewhere
- Sensitive changes — security settings, your email address — ask you to confirm your password if you have not in the last 15 minutes
- Sessions end after 2 idle hours and 24 hours at most; remember-me lasts 14 days; changing or resetting a password signs out every other session
- The admin sends a strict Content Security Policy

### Added (1.2d)

- **Users**: invite people by email — they choose their own password — change roles, suspend, and delete with their content reassigned; the last administrator cannot be removed
- `php artisan teme:user:create` and `teme:user:reset-link` for the server's operator, even when email does not work
- Settings › Security can require two-factor sign-in for chosen roles; none are required on a new site
- A security event log — sign-ins, failures counted per hour, password, two-factor, role and security-setting changes — with its viewer planned for phase 6

### Changed (1.2a)

- The architecture test now forbids concrete models in `App\Http` and `App\Actions`, closing a gap proven on 18 September 2026 (I-097)
- A PHPStan rule forbids model writes from the HTTP layer, by type (I-099)
- Passwords: minimum 15 characters, maximum 256, no composition rules

### Removed (1.2a)

- Public registration (I-101) and self-service account deletion (I-102)

## [v0.1.0-alpha.1] — Slice 1.1: Foundation

Cannot yet publish a public site.

### Added

- Laravel 13.32 application skeleton, running on PostgreSQL 18 (Docker for the database, Laravel Herd for local PHP)
- Pint, PHPStan/Larastan (level 6) and Laravel Boost, wired into a `composer check` gate
- Architecture tests (`tests/Architecture/LayeringTest.php`) mechanically enforcing that `App\Http` never touches Eloquent models directly
- `teme/contracts` package (`Teme\Contracts\Operations\Operation`, `OperationInput`) — the extension surface, dependency-free of the application and of Laravel
- `App\Cms\Support\Operations\BaseOperation` — the fixed authorize → validate → perform (transaction) → hooks → cache lifecycle every state mutation follows
- Four editorial roles (`administrator`, `editor`, `author`, `contributor`) with `spatie/laravel-permission`, and the five `content.*` permissions later policies depend on
- `contents` / `content_revisions` schema: one row per content item, JSONB `document` and `fields`, immutable revisions, circular FK pointers for `published_revision_id` / `working_revision_id`
- `Content` and `ContentRevision` Eloquent models
- `CreateDraft`, `SaveDraft`, and `PublishRevision` operations, with `ContentPolicy` — a draft can now be created, edited repeatedly (writing a new revision each time, never touching a published pointer), and published, entirely through permission-checked Operations
- `StaleRevisionException` — a second editor's save is refused rather than silently overwriting a first editor's work
