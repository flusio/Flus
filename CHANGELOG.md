# Changelog of Flus

## unreleased

### Migration notes

#### Prepare your database (to run BEFORE updating)

If your instance contains a lot of links, it is strongly recommended to run the following command **before** updating, with your current version of Flus (>= 3.0.3, < 3.1.0):

```console
flus# sudo -u www-data php cli migrations owners
```

It can take a long time, but Flus remains usable meanwhile.
Otherwise, the migrations do the same work during the update, and block Flus until they end.
If you already ran this command until its end, there is nothing more to do.

#### Stop the job worker during the update

Please stop the job worker(s) before applying the migrations, and start it (them) again once they end:

```console
flus# systemctl stop flus-worker
flus# # update Flus and apply the migrations
flus# systemctl start flus-worker
```

This is to make sure that the jobs don’t run the new code of Flus while the database is not fully migrated.

#### Supported versions

PHP 8.4+ and PostgreSQL 15 (or more) are now required to run Flus.
Please check your versions before updating Flus!

#### Recommended `FEEDS_LINKS_KEEP_MAXIMUM`

It is now recommended to set the `FEEDS_LINKS_KEEP_MAXIMUM` environment variable in your `.env` file.
The default value is 1000, but you’re free to adapt it, or comment the variable if you don’t want to limit the number of links per feed.

#### New `APP_CONTACT_URL`

It is recommended to set the `APP_CONTACT_URL` environment variable in your `.env` file to display a public contact link on the `/about/fetcher` page.

## 2026-12-09 - v3.0.4

This version fixes several security issues: upgrading is strongly recommended.

### Migration notes

Flus now refuses to fetch URLs pointing to private, loopback, link-local or otherwise reserved IP addresses (e.g. `127.0.0.1`, `192.168.1.1` or `169.254.169.254`).
Hosts without a dot (e.g. `localhost` or Docker service names) are refused as well.
If your instance fetches feeds or links from a private network, these requests will now fail.

### Security

- Validate the HTTP hosts before fetching URLs ([ae27b9c2](https://github.com/flusio/Flus/commit/ae27b9c2)), contributed by [@carfeii](https://github.com/carfeii)
- Filter the link collections returned by the API ([49e85b29](https://github.com/flusio/Flus/commit/49e85b29))
- Validate the site URL of the feeds ([073ad69e](https://github.com/flusio/Flus/commit/073ad69e))
- Strenghten scheme detection in HtmlSanitizer ([6174dd49](https://github.com/flusio/Flus/commit/6174dd49))
- Ignore the browser session cookie in the API ([a1f06a1e](https://github.com/flusio/Flus/commit/a1f06a1e))
- Prevent reusing Altcha solutions ([bed8373c](https://github.com/flusio/Flus/commit/bed8373c))
- Check the OAuth state when connecting a Mastodon account ([ce8619e1](https://github.com/flusio/Flus/commit/ce8619e1))
- Escape the titles of the entries in the feeds XSL ([ec0c0f5a](https://github.com/flusio/Flus/commit/ec0c0f5a))

### Features

- Provide a page to explain the Flus fetcher ([0e06d1fb](https://github.com/flusio/Flus/commit/0e06d1fb))

### Bug fixes

- Improve handling missing system locale ([0cf3a159](https://github.com/flusio/Flus/commit/0cf3a159))

### Documentation

- Provide instructions to report security issues ([65448bd1](https://github.com/flusio/Flus/commit/65448bd1))

### Maintenance

- Consolidate tests relying on different link URLs ([66fa66ab](https://github.com/flusio/Flus/commit/66fa66ab))

## 2026-11-25 - v3.0.3

### Migration notes

After upgrading, please run the following command at a quiet moment:

```console
flus# sudo -u www-data php cli migrations owners
```

It prepares the database for organizations and can take a long time on large instances.
If it fails, run it again: it resumes where it stopped.
Running it is optional: Flus 3.1 will come with an automatic (but blocking) migration.

### Maintenance

- Provide a command to migrate owners asynchronously ([fa9fb314](https://github.com/flusio/Flus/commit/fa9fb314))
- Save who stored a link in a collection ([ae6ecf6e](https://github.com/flusio/Flus/commit/ae6ecf6e))
- Fix notes table's index names ([3b31747f](https://github.com/flusio/Flus/commit/3b31747f))

### Developers

- Introduce the concept of Owner ([142b6de7](https://github.com/flusio/Flus/commit/142b6de7))
- Allow to pass any value to `Pivot::attach()` ([9bb17d3d](https://github.com/flusio/Flus/commit/9bb17d3d))
- Update to Minz 2.5.0 ([3dcd823d](https://github.com/flusio/Flus/commit/3dcd823d))

## 2026-11-13 - v3.0.2

### Features

- Allow to filter streams' links by publication date ([a419d079](https://github.com/flusio/Flus/commit/a419d079))

### Bug fixes

- Avoid duplicating links ([9a93322a](https://github.com/flusio/Flus/commit/9a93322a))
- Check images are not too large before saving them ([f94fb62e](https://github.com/flusio/Flus/commit/f94fb62e), [7a6e3c17](https://github.com/flusio/Flus/commit/7a6e3c17))
- Wrap long tag labels ([01c9cfb2](https://github.com/flusio/Flus/commit/01c9cfb2))
- Stop checking journal candidates after leaving the page ([afe823a4](https://github.com/flusio/Flus/commit/afe823a4))
- Handle invalid `null` values in the API ([ab416936](https://github.com/flusio/Flus/commit/ab416936))

### Maintenance

- Update the dependencies ([d36fcc0c](https://github.com/flusio/Flus/commit/d36fcc0c), [72a21456](https://github.com/flusio/Flus/commit/72a21456), [e13181a5](https://github.com/flusio/Flus/commit/e13181a5), [e26699f9](https://github.com/flusio/Flus/commit/e26699f9), [4acf3e2f](https://github.com/flusio/Flus/commit/4acf3e2f))
- Improve performance when getting journal candidates ([e237933c](https://github.com/flusio/Flus/commit/e237933c))
- Improve performance when counting links in feeds ([ea1ba799](https://github.com/flusio/Flus/commit/ea1ba799))
- Improve performance when cleaning media ([85a98a25](https://github.com/flusio/Flus/commit/85a98a25))
- Add an index on `collections.feed_url` ([dff74a78](https://github.com/flusio/Flus/commit/dff74a78))
- Add collection shares `NOT NULL` and index ([b712039f](https://github.com/flusio/Flus/commit/b712039f))

### Documentation

- Recommend to disable PostgreSQL JIT compilation ([2aa572e8](https://github.com/flusio/Flus/commit/2aa572e8))

### Developers

- Fix and homogenize the docker/bin scripts ([cadab1e1](https://github.com/flusio/Flus/commit/cadab1e1))
- Refactor handling images ([cdde8d72](https://github.com/flusio/Flus/commit/cdde8d72), [af85ec38](https://github.com/flusio/Flus/commit/af85ec38), [536dabe1](https://github.com/flusio/Flus/commit/536dabe1))
- Refactor building Memoizer keys ([e66a4f83](https://github.com/flusio/Flus/commit/e66a4f83))
- Refactor the Collection model ([3a92be85](https://github.com/flusio/Flus/commit/3a92be85), [7caee897](https://github.com/flusio/Flus/commit/7caee897), [0dfb1432](https://github.com/flusio/Flus/commit/0dfb1432), [c1abb857](https://github.com/flusio/Flus/commit/c1abb857), [987c56d8](https://github.com/flusio/Flus/commit/987c56d8), [d2ee1382](https://github.com/flusio/Flus/commit/d2ee1382), [928b9bf5](https://github.com/flusio/Flus/commit/928b9bf5), [c95a1498](https://github.com/flusio/Flus/commit/c95a1498), [1ee36e9a](https://github.com/flusio/Flus/commit/1ee36e9a))
- Refactor the User model ([8efdbf50](https://github.com/flusio/Flus/commit/8efdbf50), [ca6ce8f4](https://github.com/flusio/Flus/commit/ca6ce8f4))
- Refactor Pivot models with a dedicated class ([01f68361](https://github.com/flusio/Flus/commit/01f68361), [e94d5efe](https://github.com/flusio/Flus/commit/e94d5efe), [6b034594](https://github.com/flusio/Flus/commit/6b034594), [6d22d18f](https://github.com/flusio/Flus/commit/6d22d18f))
- Split Stream into several traits ([4b6bb49d](https://github.com/flusio/Flus/commit/4b6bb49d))
- Always compute link publication date in `list` methods ([c6f0fa3b](https://github.com/flusio/Flus/commit/c6f0fa3b))
- Move last classes from the dao folder ([51ba1c25](https://github.com/flusio/Flus/commit/51ba1c25))
- Preload collection and stream shares ([fdfce922](https://github.com/flusio/Flus/commit/fdfce922))
- Refactor getting link count in lists ([83953f01](https://github.com/flusio/Flus/commit/83953f01))
- Move Fetchable trait under links ([b900dc08](https://github.com/flusio/Flus/commit/b900dc08))
- Refactor checking access to hidden links ([1bc18019](https://github.com/flusio/Flus/commit/1bc18019))
- Improve performance of `LinkList::sharedWith` ([edfe60fa](https://github.com/flusio/Flus/commit/edfe60fa))

## 2026-10-28 - v3.0.1

### Features

- Put OPML actions on the "Sources" pages ([85c5b73a](https://github.com/flusio/Flus/commit/85c5b73a))
- Allow to follow sources from the stream sources ([f44b9798](https://github.com/flusio/Flus/commit/f44b9798))
- Add a button to unselect all sources in the stream filters ([42b28356](https://github.com/flusio/Flus/commit/42b28356))

### Bug fixes

- Fix display of the number of results when searching links ([9df39cc1](https://github.com/flusio/Flus/commit/9df39cc1))
- Handle unreachable Mastodon hosts properly ([95048a03](https://github.com/flusio/Flus/commit/95048a03))

### Maintenance

- Update the dependencies ([867e9c35](https://github.com/flusio/Flus/commit/867e9c35))
- Load only the feed links matching the fetched entries when synchronizing feeds ([8e03364a](https://github.com/flusio/Flus/commit/8e03364a))
- Ignore the feed entries that don't match min/max/period constraints when synchronizing feeds ([d17faf58](https://github.com/flusio/Flus/commit/d17faf58))
- Remove the `links.fetched_error` column ([beb90bfd](https://github.com/flusio/Flus/commit/beb90bfd))

### Developers

- Add a `Belt::slugify` method ([baac9567](https://github.com/flusio/Flus/commit/baac9567))
- Refactor generating OPML ([67c19b6d](https://github.com/flusio/Flus/commit/67c19b6d))
- Allow to test unreachable URLs with the mock server ([79497a82](https://github.com/flusio/Flus/commit/79497a82))
- Fix the target branches on the CI ([27285d8f](https://github.com/flusio/Flus/commit/27285d8f))

## 2026-10-11 - v3.0.0

### Migration notes

The file to import default "read later" links has been renamed: `data/default-bookmarks.atom.xml` becomes `data/default-read-later.atom.xml`.

The `/bookmarks` page is now served at `/read/later`.
The `/news` page is now served at `/journal`.
The old URLs redirect permanently.

In the archives exported by the users, `bookmarks.atom.xml` is renamed to `read-later.atom.xml` and `news.atom.xml` is renamed to `journal.atom.xml`.

A new `DB_CLEANER_WORK_MEM` environment variable allows you to increase the memory used by PostgreSQL when deleting the old links.
With a lot of links, it avoids writing big temporary files on disk every night.
See `env.sample` for more information.

Reminder: **a migration must have been applied manually when you upgraded to Flus 2.5.0.**
If you didn't yet, please run **before upgrading to Flus 3.0.0:**

```console
flus# sudo -u www-data php cli migrations setup-url-statuses
```

This command takes two optional parameters:

- `--batch-size=INT` to change the size of the batches (1000 by default)
- `--dry-run` to not apply the migration immediately, but to get how many data will be migrated.

### Features

- Enable streams for everyone! ([14f42f2a](https://github.com/flusio/Flus/commit/14f42f2a))
- Add more ways to search links / improve the search engine ([b952056a](https://github.com/flusio/Flus/commit/b952056a), [3f2f99e8](https://github.com/flusio/Flus/commit/3f2f99e8), [1b4285a8](https://github.com/flusio/Flus/commit/1b4285a8), [e1379b47](https://github.com/flusio/Flus/commit/e1379b47))
- Allow to customise sources' name and illustration ([7fb630e1](https://github.com/flusio/Flus/commit/7fb630e1))
- Add a toolbar to the text editor ([74d19b97](https://github.com/flusio/Flus/commit/74d19b97))
- Extend the session duration on visits ([e6c534a7](https://github.com/flusio/Flus/commit/e6c534a7))
- Allow to go to sources directly from link timelines ([55b59249](https://github.com/flusio/Flus/commit/55b59249))
- Provide a "skip to navigation" button ([8120bbe7](https://github.com/flusio/Flus/commit/8120bbe7), [0daa3613](https://github.com/flusio/Flus/commit/0daa3613))
- Display the last activity date in sessions ([f2466b6a](https://github.com/flusio/Flus/commit/f2466b6a))

Streams:

- Allow to make a stream public ([2fe05d15](https://github.com/flusio/Flus/commit/2fe05d15), [cd0c581d](https://github.com/flusio/Flus/commit/cd0c581d))
- Allow to share a stream to other users ([a9f45273](https://github.com/flusio/Flus/commit/a9f45273))
- Allow to select several sources in streams ([e92ea28a](https://github.com/flusio/Flus/commit/e92ea28a))
- Export and import streams ([29afae2c](https://github.com/flusio/Flus/commit/29afae2c), [210de0c0](https://github.com/flusio/Flus/commit/210de0c0), [f74a2cbc](https://github.com/flusio/Flus/commit/f74a2cbc))
- Provide Atom feed and OPML for streams ([a870df6e](https://github.com/flusio/Flus/commit/a870df6e), [4bd0641a](https://github.com/flusio/Flus/commit/4bd0641a), [34760849](https://github.com/flusio/Flus/commit/34760849), [45f3458b](https://github.com/flusio/Flus/commit/45f3458b))
- Make "has unread" depend on the current user ([41942243](https://github.com/flusio/Flus/commit/41942243))
- Display "Today" and "Yesterday" in streams ([6a3bea86](https://github.com/flusio/Flus/commit/6a3bea86))
- Display the total number of links ([19a9218b](https://github.com/flusio/Flus/commit/19a9218b))
- Localize the time format of links ([25c81676](https://github.com/flusio/Flus/commit/25c81676))

### Improvements

- Rename "News" into "Journal" ([20ef24c0](https://github.com/flusio/Flus/commit/20ef24c0))
- Rename "feed" to "source" in the Journal ([2b0b4e2c](https://github.com/flusio/Flus/commit/2b0b4e2c))
- Improve the onboarding and mention the streams ([1f8dacd9](https://github.com/flusio/Flus/commit/1f8dacd9))
- Remove URL share from the "Access" modals ([7aa822d6](https://github.com/flusio/Flus/commit/7aa822d6))
- Decrease link, collection and profile illustration sizes ([63f0325f](https://github.com/flusio/Flus/commit/63f0325f))
- Decrease margin around "Select" buttons in sources ([cd5c5d30](https://github.com/flusio/Flus/commit/cd5c5d30))

### Bug fixes

- Don't delete users if subscription is ongoing ([cd27e8c0](https://github.com/flusio/Flus/commit/cd27e8c0))
- Fix the outline visibility in the popups ([c7dc0124](https://github.com/flusio/Flus/commit/c7dc0124))
- Don't change scroll position when writing in editor ([58be1e8d](https://github.com/flusio/Flus/commit/58be1e8d))
- Don't animate chevron on state restoration in details ([4926b1e1](https://github.com/flusio/Flus/commit/4926b1e1))
- Fix the format of displayed datetimes ([c7613902](https://github.com/flusio/Flus/commit/c7613902))
- Display the "empty news" popup above the button ([b35dd6ee](https://github.com/flusio/Flus/commit/b35dd6ee))
- Redirect to links if link is deleted from its own page ([9b6714ff](https://github.com/flusio/Flus/commit/9b6714ff))
- Handle revoked Mastodon access ([4a4bbf21](https://github.com/flusio/Flus/commit/4a4bbf21))
- Track users last activity on API calls ([7e8be489](https://github.com/flusio/Flus/commit/7e8be489))

### Maintenance

- Improve performance when fetching links ([0ff010d2](https://github.com/flusio/Flus/commit/0ff010d2))
- Make possible to set `work_mem` when cleaning links ([d9f383b7](https://github.com/flusio/Flus/commit/d9f383b7))
- Add indexes to list read and read later links ([6c4c2176](https://github.com/flusio/Flus/commit/6c4c2176))
- Count rows without fetching entire rows ([e0f200f0](https://github.com/flusio/Flus/commit/e0f200f0))
- Log fetch errors by URL instead of by links ([15d90447](https://github.com/flusio/Flus/commit/15d90447), [cf8bab76](https://github.com/flusio/Flus/commit/cf8bab76))
- Fix active users statistics ([ea1e789a](https://github.com/flusio/Flus/commit/ea1e789a))
- Update the dependencies ([aa8db4a3](https://github.com/flusio/Flus/commit/aa8db4a3), [05d2f3c8](https://github.com/flusio/Flus/commit/05d2f3c8))

### Documentation

- Set up contribution instructions ([b6fe93d6](https://github.com/flusio/Flus/commit/b6fe93d6))
- Split the changelog ([39852166](https://github.com/flusio/Flus/commit/39852166))
- Update README description and screenshots ([853af21d](https://github.com/flusio/Flus/commit/853af21d))

### Developers

- Set up the streams for all the users ([e6f84016](https://github.com/flusio/Flus/commit/e6f84016))
- Allow to open modal from a DOM template ([7b868ea3](https://github.com/flusio/Flus/commit/7b868ea3))
- Improve the validation of tags ([0c94dd42](https://github.com/flusio/Flus/commit/0c94dd42))
- Normalize View parameters ([1f4d1181](https://github.com/flusio/Flus/commit/1f4d1181))
- Extract a partial to generate hidden inputs ([7835b28c](https://github.com/flusio/Flus/commit/7835b28c))
- Refactor `User::refreshLastActivity()` ([b19c6e45](https://github.com/flusio/Flus/commit/b19c6e45))
- Extract the Markdown fields in a dedicated template ([9ca1b49c](https://github.com/flusio/Flus/commit/9ca1b49c))
- Don't display time filter in profile OPML ([c6796c42](https://github.com/flusio/Flus/commit/c6796c42))
- Refactor getting collection feed URL ([e9f4b158](https://github.com/flusio/Flus/commit/e9f4b158))
- Refactor User follow-related methods ([19e20202](https://github.com/flusio/Flus/commit/19e20202))
- Extract traits from Share/Unshare collection forms ([11877cc7](https://github.com/flusio/Flus/commit/11877cc7))
- Cleanup groups on followed collections ([630d43e3](https://github.com/flusio/Flus/commit/630d43e3))
- Remove deprecated code ([f5b347f8](https://github.com/flusio/Flus/commit/f5b347f8))

Preloading:

- Display number of notes in all lists with preloading ([5df73671](https://github.com/flusio/Flus/commit/5df73671))
- Preload the notes in the feeds ([bd14d498](https://github.com/flusio/Flus/commit/bd14d498))
- Preload follows in User instead of Collection ([435c85bd](https://github.com/flusio/Flus/commit/435c85bd))

URL statuses:

- Remove migration to setup UrlStatuses ([61ffaba9](https://github.com/flusio/Flus/commit/61ffaba9))
- Delete bookmarks/read/never collection types ([104a7ee8](https://github.com/flusio/Flus/commit/104a7ee8), [8e13d678](https://github.com/flusio/Flus/commit/8e13d678), [cecedb17](https://github.com/flusio/Flus/commit/cecedb17), [2f2778f3](https://github.com/flusio/Flus/commit/2f2778f3))
- Finish to rename bookmarks into read later ([1a4f2dee](https://github.com/flusio/Flus/commit/1a4f2dee))
- Rename the "never" concept to "dismiss" ([866b1838](https://github.com/flusio/Flus/commit/866b1838))

## Older versions

The changes of the previous major versions are listed in dedicated files:

- [Flus 2.x](/docs/changelogs/v2.md)
- [Flus 1.x](/docs/changelogs/v1.md)
- [Flus 0.x](/docs/changelogs/v0.md)
