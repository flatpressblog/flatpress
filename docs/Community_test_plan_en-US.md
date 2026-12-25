# Help test FlatPress 1.6 RC1

**Five minutes is enough.** Pick one test. Tell us what worked or where you got stuck.
RC1 means “release candidate 1”. This is a test version of FlatPress 1.6.

If you know FlatPress 1.5.1, try something you often do. You can also try
the new tags, audio and video players, or Mastodon sharing.

| Start here | What you need |
| --- | --- |
| [1. Just visit the blog](#1-just-visit-the-blog) | A browser and a link to a test blog |
| [2. Write your first test post](#2-write-your-first-test-post) | A test login and permission to write |
| [3. Explore your own test blog](#3-explore-your-own-test-blog) | Your own copy of RC1 |
| [4. Optional tests for experienced users](#4-optional-tests-for-experienced-users) | Email, a Mastodon test account or a blog prepared for a move |

**No test link?** You can [set up a separate blog](#set-up-a-separate-blog)
on your usual web space or ask in the [FlatPress forum](https://forum.flatpress.org/)
for a test link. You do not need a separate server or programming skills.

The button names below are in English. If a feature is turned off on a shared
blog, skip it. If you see a button that does nothing, [tell us](#tell-us-what-happened).

## Set up a separate blog

**Skip this if you have a test link.** Allow about 15 minutes. You need web
space that runs PHP and a way to upload files. Your host can help with both.

**Keep your live blog as it is.** Start with an empty folder. Never upload
RC1 over your live blog or copy your old `fp-content` folder into RC1.

1. Get the RC1 ZIP file from the test announcement. Unzip it on your computer.
2. Open your host’s file manager. In your website’s main folder, create a
   **new** folder called `fp-test`. If your blog is in `blog`, put `fp-test`
   beside it. If that name is taken, use another name throughout this guide.
3. On your computer, find the folder that contains `setup.php`. Upload all
   its contents to `fp-test`. You should now see `fp-test/setup.php`.
   **Stop if asked to replace files.** Check that you chose the empty folder.
4. Open `https://example.org/fp-test/setup.php` in your browser. Replace
   `example.org` with your domain. On the welcome screen, choose **Next**.
   Setup tries to use your browser’s language. You can change the blog
   language [after setup](#language-and-dates).
5. On **Create user**, fill in the fields below. Choose **Next**.

   | Field | What to enter |
   | --- | --- |
   | **Username** | A test name using letters and numbers, without spaces. It may appear on posts. |
   | **Password** | A long, unique password without spaces. Keep it private. |
   | **Re-type password** | The same password again. |
   | **Home Page** | Check the suggested address. It should include your test folder, like `https://example.org/fp-test/`. |
   | **E-Mail** | An address you control. Use a test mailbox if possible. |

6. On **Done**, choose **how the home page looks like**. Bookmark this page.

**What you should see**

Your test blog has one welcome post. The menu is at
the top. Scroll to the bottom for **Log in**. If setup stops, note the step
and the message. Ask your host for help if FlatPress cannot save files.

## 1. Just visit the blog

**You need** a test link. Stay signed out. Start with this five-minute visit.

### Read a post and find it again

1. On a new English blog, choose **[Read more…]** under **Welcome to FlatPress!**
   On a shared blog, you can open any post by its title.
2. Copy the address from your browser. Open it in a new tab.
3. Go to **Home**. Find **Search**, type a word from the title, like `Welcome`,
   and choose **Search**. Open the result.
4. Try **About** at the top and **Privacy Policy** at the bottom. Go back to **Home**.

**What you should see**

Both the copied address and the search result open
the same full post. The menu links stay on the test blog. If you used
`/fp-test/`, the addresses should still include it.

[Send your result](#tell-us-what-happened) now or try another test.

### Pictures, video and sound

- [ ] **Photos.** Open the full welcome post. Look under **Themes**. Open a
  picture, move to the next one and close it. You should be back at the post.
- [ ] **Audio or video.** A new blog has no clips yet. If you see a player,
  press **Play**, pause, then press **Play** again. The clip should continue
  where you paused. You can also [add your own clip](#add-a-picture-or-clip).
- [ ] **Video from another site.** If you see a notice, only continue if you
  want to connect to that site. Can you play the video after you agree?
- [ ] **Cookie notice.** Choose **Okay**. Open another page in the same window.
  The notice should stay closed.

### Phones and keyboards

- [ ] Turn your phone sideways and back, or zoom in on a computer. Can you
  reach the menus, search box and player controls without text overlapping?
- [ ] With the Stringendo style, switch your device from light to dark.
  The blog should follow. Check the text, links and comment box.
- [ ] Press **Tab** to move between links. You should see which link is selected.
  Press **Enter** to open it.

### Leave a comment

**You need** a post where test comments are welcome. Anyone may see your words.

1. Choose **Add a comment** or open the comments below the post. Use a made-up
   name. Leave **Email** and **Web** blank.
2. If you see a Mastodon sharing box, it should start unchecked. Leave it unchecked.
3. Type `Tea & coffee at the café 😀`. Answer the math question if you see one.
   Choose **Add** once.

**What you should see**

Your comment appears once, or a message says it
needs approval. After it appears, look for the recent comments on **Home**.
Choose the post title beside your comment. The link should take you to it.

### Feeds

A feed lets you read new posts or comments in a feed reader. If you already
use one, try **RSS** or **ATOM** under **Subscribe**. You should see posts.
After a comment appears, try adding the blog address in your reader. If it
offers a separate comments feed, open it. You should see comments there.
Refresh after a new post or comment appears and follow its link.

## 2. Write your first test post

**You need** a test login and about 10 minutes. Use made-up text. Work only
on your own posts. Ask before publishing on a shared blog. A connected blog
may also send posts to Mastodon.

### Write and preview

1. Choose **Log in** at the bottom of the blog. Enter your test username and
   password. Choose **Login**, then **Entries → Write Entry** in the admin area.
2. In **Subject**, type `Café walk 😀`. On a shared blog, add a number so you
   can spot your post. In **Content**, type `We saw a blue boat.`
3. Select `blue`. Use the bold button or press **Ctrl+B** (**Command+B** on a Mac).
   Choose **Preview**.

**What you should see**

Only **blue** is bold in the sentence. In the editor,
you may see `[b]blue[/b]`. FlatPress adds these marks for you.

### Add a tag and save a draft

A **tag** is a keyword that groups posts by topic. A **draft** is a post
you can work on before visitors see it.

1. Scroll past **Insert the keywords**. That field is for search engines.
   Find **Keyword** just above **Categories**. Type `river` and press **Enter**.
   Repeat with `River`. You may see both words for now.
2. Under **Saving options**, tick **Draft entry** before choosing **Save&Continue**.
3. Open **Entries → Manage Entries**. Look for your title under **Drafts**.
4. Leave this window open. On your phone or in another browser, open the test
   blog without signing in. You can also use a private window in the same browser.

   - Chrome or Edge on Windows — **Ctrl+Shift+N**
   - Firefox on Windows — **Ctrl+Shift+P**
   - Safari on Mac — **Command+Shift+N**

5. As a visitor, check the home page and search for `walk`.

**What you should see**

You can find your draft in the admin area. Visitors
should not see it. If they can, stop and [report it privately](#report-a-security-problem).

### Publish and edit

Only continue if you have permission to publish.

1. In the first window, open your draft. Untick **Draft entry** and choose **Publish**.
2. In the visitor window, refresh **Home**. Open your post. Check the accent,
   emoji and bold word. There should be just one river tag after saving.
3. Select the tag. Find your post in the list and open it again.
4. In the first window, open **Entries → Manage Entries** and choose **Edit**
   beside your post. Change `boat` to `bike` and choose **Publish**.
5. Refresh the post in the visitor window.

**What you should see**

The word is now `bike`. The address is the same.

### Try the editor

Start a new post and give it a title. These shortcuts are optional.
On a Mac, use **Command** instead of **Ctrl**. Use **Preview** after each test.
You can leave without publishing.

- [ ] Select a word. Try **Ctrl+I** for italics, **Ctrl+U** for underline or
  **Ctrl+Shift+X** to cross it out.
- [ ] Try **Ctrl+Shift+7** for a numbered list or **Ctrl+Shift+8** for bullets.
  Type one item after each `[*]`. Undo with **Ctrl+Z** and redo with **Ctrl+Y**
  or **Command+Shift+Z** on a Mac. Check the list in the preview.
- [ ] Paste `https://www.flatpress.org/` into the editor. Select it and press
  **Ctrl+K**. The link in the preview should open the FlatPress website.

## 3. Explore your own test blog

[Page links](#page-links-and-archives) · [Tags](#tags-and-related-posts) ·
[Categories](#categories) · [Media](#add-a-picture-or-clip) · [Pages](#pages-and-menus) ·
[Styles](#appearance-and-settings) · [Language](#language-and-dates) ·
[Links](#links-and-updates) · [Plugins](#try-a-plugin) · [Comments](#manage-comments-and-test-contact)

Use your separate RC1 blog. Sign in as the owner. Try one section at a time.
Write down the old value before changing a setting. Put it back afterwards.

### Page links and archives

**You need** two published posts. The welcome post and your
[Café walk post](#publish-and-edit) are enough.

1. In **Configuration**, change **Number of posts per page** to `1`.
   Choose **Save Changes**.
2. On the blog, choose **Next Page**, then **Previous Page**.
3. Open a year under **Archives** and choose a month. Check the dates.
   If a month or category has a second page, try that link too.
4. Restore the old number of posts per page.

**What you should see**

Going back brings you to the same first title.
As you move through a month or category, the posts should still belong to it.

### Tags and related posts

**You need** two posts of your own. For example, publish `Park walk` with
the text `We saw a duck.` Give it the same `river` tag as `Café walk`.

1. Open **Widgets** in the admin area. A widget is a block on your blog,
   like the search box. Under **Available Widgets**, find **Tag** and **Related**.
2. On a computer, press and hold **Tag** for a moment. Drag it onto a block
   in **Right bar**. Repeat with **Related**. Choose **Save Changes**.
3. Refresh the blog. Look for **Keywords**. On a small screen, scroll below
   the posts. Choose the river tag and open one of your posts.
4. Look under **Related Entries**. You should see the other post there.
5. Edit one post. Add `park` beside `river` and publish again. Try both tags.
   In the editor, click the `park` tag to remove it. Publish again.

**What you should see**

The river tag finds both posts. A post never lists
itself as related. After the last edit, only the river tag remains on that post.

### Categories

A category is a section of your blog. You can group several posts in it.

1. Open **Entries → Manage Categories**. If the box is empty, paste `Walks :1`
   and choose **Save**. If it already has text, use an existing category.
2. Refresh the blog. Look for the name under **Categories**.
3. Edit your test post. Tick the category and choose **Publish**. Open the
   category on the blog.

**What you should see**

The category name appears as soon as you refresh.
After publishing, your post appears in that category.

### Add a picture or clip

**You need** a small JPG picture, MP3 sound file or MP4 video you made and
are happy to share. Pick just one. Keep its file type. Changing the letters
after the dot does not turn a file into a different kind of file.

1. Give the file the matching name below. If the name is taken, use another
   name in both the file and the line you paste.
2. In **Uploader**, select the file and choose **Upload**.
3. Open **Entries → Write Entry**. Give the post a title and write a short
   sentence. On the next line, paste the matching example into **Content**.
   These marks tell FlatPress where to put your picture or player.

   | File name | What to paste |
   | --- | --- |
   | `walk.jpg` | `[img="images/walk.jpg" width="240"]` |
   | `walk.mp3` | `[audioplayer="attachs/walk.mp3"]` |
   | `walk.mp4` | `[videoplayer="attachs/walk.mp4"]` |

4. Choose **Preview**.

**What you should see**

The picture keeps its shape. For sound or video,
you should see a player. Try pausing and starting again.

### More picture tests

- [ ] **Where is it used?** Publish the post with your new picture. Go to
  **Uploader → Media manager**. Find `walk.jpg`. Under **# use**, click the
  number **1** to find your post. Remove the picture line from the post,
  leave some text and publish again. The count should return to 0.
- [ ] **Captions.** Under **Uploader → Gallery captions**, choose the
  sample gallery **Leggero-Themepreview** and click **Select gallery**.
  Add a short caption to one photo and choose **Save captions**. Open the photo
  under **Themes** in the full welcome post. Does the caption match the picture?
- [ ] **Link previews.** If a post or page is public and has a picture, paste
  its address into a message draft in an app that shows previews. The app may
  fetch the page. Check the title and picture. Discard the draft without sending.

### Pages and menus

1. Go to **Statics → Write Static**. Use `walks` for **Page Name**, `Our walks` for
   **Subject** and `We meet on Sunday.` for **Content**. Choose **Publish**.
2. In **Statics → Manage Statics**, choose **View** beside your page.
   Edit it, change Sunday to Monday and publish again. Refresh the page.
   It should say Monday. It should not appear in the list of blog posts.
3. Edit the sample **About** page. Add a short line and publish. Choose
   **About** in the top menu. You should see your change there too.

### Appearance and settings

- [ ] **Widgets.** Under **Widgets**, move **SearchBox** higher in **Right bar**.
  Choose **Save Changes** and refresh the blog. Check the order and try a search.
  The top and bottom menus should still work.
- [ ] **Styles.** Under **Themes → Styles**, choose another style. Check a post,
  the menu and the comment box on a small screen. Go back to your first style.
  If **Themes** lists another theme, try the same checks with it.
- [ ] **On a phone.** Open **Entries → Manage Entries**. Can you tell which
  **Edit** button belongs to each title? Open the comment count beside a post.
  Check the list and **Uploader → Media manager** too.

### Language and dates

1. Under **Configuration**, find **Language**. Note where it is so you can
   find it again after changing the language.
2. Pick another language you can read. Choose **Save Changes**. Try Simplified
   Chinese if you read it.
3. Open the blog. Check the menus, month names and day of the week on a post
   against your calendar. Switch back to your first language.

**What you should see**

The labels change. The date still matches the
calendar. Your own words and the sample posts stay in their original language.

### Links and updates

- [ ] **Links.** In **Plugins → BBCode**, try **Open links in a new tab or window**.
  Choose **Save configuration**. Try the [editor link](#try-the-editor) with
  the option on and off. It should open in a new tab or window only when on.
  With **Inline HTML** off, the editor should hide the HTML button.
- [ ] **Post addresses.** In **Plugins → PrettyURLs Config**, try **Automatic**
  and **Save settings**. Leave the file editor alone. Open the emoji post
  from the home page and from search. Both links should work, even if the
  address contains a question mark. Check the domain and test folder too.
  If you started on `https://`, the links should keep it.
- [ ] **Updates.** Choose **Maintain → Check for updates**. Look for version
  information or a message explaining why the check failed. You do not need
  to install anything.

### Try a plugin

A plugin adds a feature to your blog. This one adds notes below a post.

In **Plugins → Manage Plugins**, find **FootNotes**. If it is off, choose
**Enable**. Copy these lines into a new post, give it a title and choose **Preview**.

```text
We crossed the *river* on foot.[^1]

[footnotes]
[^1]: The bridge was closed.
```

The word “river” should be in italics. Select the little number to find the
note. Use the arrow to return. If you enabled FootNotes, choose **Disable**
afterwards and check that **Enable** appears again.

### Manage comments and test contact

**You need** a [test comment](#leave-a-comment). Keep a visitor window open
so you can see your changes. The contact test also needs a blog that can send email.

- [ ] **Approval.** If the comment needs approval, go to **Entries →
  Comment Center → Show blocked comments**. Choose **Publish** for your test comment.
  It should appear once on the post.
- [ ] **Edit.** In **Entries → Manage Entries**, choose the comment count beside
  the post. Edit your test comment and save. Refresh the post and home page
  in the visitor window. The new text should appear in both places.
- [ ] **Delete.** Delete only your test comment. Refresh both pages. The old
  comment should be gone from the post and from the list of recent comments.
- [ ] **Contact.** While signed out, open **Contact**. Use a test name and leave
  **Message** empty. Answer the math question and choose **Send**. Look for a
  message telling you what is missing. Add `Tea & coffee at the café`, answer
  the new question and send once. Check the result on screen and the blog
  mailbox, including the spam folder.

### Sign out and back in

1. Choose **Logout** and confirm if asked. Open the admin area again.
   You should need to sign in.
2. Try a wrong password once. You should see an error.
3. **Wait at least 30 seconds.** Then enter the correct password.

**What you should see**

You are back in the admin area.

## 4. Optional tests for experienced users

Choose [Newsletter](#newsletter), [Mastodon](#mastodon) or [Moving a test blog](#moving-a-test-blog).
If none of these apply, [finish here](#finish-up).

### Newsletter

**You need** your own test blog that can send email and a mailbox you
control. Use an address that is not already on the subscriber list.

1. Find **Newsletter** on the blog. Open the privacy policy and read it.
   Go back to the original tab. If you agree, enter your address, tick the
   box and choose **Subscribe**. Wait for the first email. Leave its link alone.
2. Go back to **Home**. Sign up again with the same address. Wait for the
   second email. Check your spam folder if needed.
3. Open the link in the **first** email. It should now be invalid.
   Open the link in the **second** email. It should confirm your subscription.
   On an English blog, check that the heading and message are both in English.
4. In the admin area, open **Plugins → Newsletter**. Your address should appear once.
5. **Stop if anyone else is on the list.** If only your address appears,
   choose **Send newsletter to the subscribers now**. This sends real email.
   In the newsletter, choose **Unsubscribe newsletter**. Reload the list.

**What you should see**

Reading the privacy policy does not stop you from
signing up. Only the newest link works. After you unsubscribe, your address
is gone from the list.

### Mastodon

**Just visiting?** If the blog shows a Mastodon profile, open it.
The account name should match. You need no account for this check.

**Already connected?** Only continue with your own test blog and a separate
Mastodon test account. Posts and replies can be public. Sync can also change
older posts. Skip this section if the account contains anything you want to keep.

To sync, open **Plugins → Mastodon** and choose **Run normal synchronization now**.
This copies changes between the two sites. Check **Status** after each run.

- [ ] **From the blog.** Publish a short post with the tag `river`. Sync. Look for
  one Mastodon post with `#river` or `#River`. Edit the text in FlatPress
  and sync again. Check for an update without a second copy.
- [ ] **From Mastodon.** If imports are on, write a new public test post with
  `#walk` and a photo or short clip. Sync. Check the text, tag and media in FlatPress.
- [ ] **Replies.** If comment sharing is on, leave a comment while signed out
  with the sharing box unchecked. After sync it should stay on the blog only.
  If you agree to share, try another comment with the box checked. Look for
  it as a reply on Mastodon after approval and sync. If imports are on, check
  that a new reply on Mastodon reaches the right blog post.

### Moving a test blog

Skip this unless you or your host have moved a separate test blog and prepared
it for **Location migration mode**. A fresh installation does not need this step.

1. Sign in at the new address. Look for **Location migration mode is active**.
2. Choose **Open configuration**. Check **Blog URL**. Only save if it shows the
   correct new address, including the test folder. Choose **Save Changes**.
3. Go back to **Main**. The notice should be gone. Open a post, a picture and
   **About**. Check that each uses the new address.

## Finish up

If you signed in, choose **Logout** and confirm if asked. Open the admin area
again. You should need to sign in.

Keep any test results you want to share before removing the blog.
When you no longer need your own test blog, double-check the folder name in
your file manager. Remove **only the test folder**. If you tried Mastodon,
check the test account too. Removing the blog can leave shared posts online.

## Tell us what happened

Reply to the test announcement, post in the [FlatPress forum](https://forum.flatpress.org/)
or [open a GitHub issue](https://github.com/flatpressblog/flatpress/issues).
A short note helps, even if everything worked. Tell us which version you
tried, if you know it. Include your device, browser, steps and result.

> FlatPress 1.6 RC1 in a new folder, Firefox on Android.
> I tapped the river tag and expected to see my post.
> The list was empty both times I tried.

If you remember how it worked in 1.5.1, tell us what changed. You do not need
to repeat the test on your live blog. Leave out passwords, private links and
personal details. Check screenshots for email addresses and sign-in details.

### Report a security problem

If you see a draft while signed out or notice another possible security problem,
email [hello@flatpress.org](mailto:hello@flatpress.org) privately.
Please keep the details out of the forum.

Thank you for testing FlatPress!
