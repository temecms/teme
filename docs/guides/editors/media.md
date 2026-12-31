---
title: Media
audience: editors
kind: task
who: Authors, editors and administrators upload; editors and administrators edit any file
screens:
  - media.index
  - media.edit-image
sources:
  - resources/js/pages/media
  - resources/js/components/media
  - resources/js/components/media-drawer.tsx
  - app/Domain/Media
---

# Media

**Media** holds every file the site uses: images, video, audio and documents. You add a file once and place it in as many items as you like.

## To upload

1. Open **Media**.
2. Choose **Upload**, or drop files anywhere on the page.
3. Watch the upload list. If a file didn't upload, the list says why. Choose **Retry** on it.

If a file is already in the library, the upload list says so: "Already in the library as" and the name. Choose **Use the existing one** to keep a single copy, or **Upload anyway** to add it again.

You can also upload from inside the editor, when you add an image to an item. The file lands in the same library.

An SVG, the kind of file a logo is often drawn in, is cleaned as it uploads: scripts, links, animation and anything it would fetch from another site are taken out, and the drawing stays. An SVG can't be cropped or turned here, and social networks don't show one on their cards, so use a photo or a PNG as an item's featured image.

An administrator can have a new picture's title and alt text start from its file name, in *Settings › Media*, under *Uploads*. A picture named `harbour-at-dawn.jpg` then starts as "Harbour at dawn". Check the alt text all the same: a file's name may not say what the picture shows. This is off until someone turns it on.

## To find a file

- Search by file name, title or alt text with **Search media**.
- Filter by type (**Images**, **Video**, **Audio**, **Documents**), by date, by **Mine** or **Unused**, and by **Missing alt text**.
- Switch between **Grid** and **List** to suit the job. The grid shows pictures; the list shows details.
- **Clear filters** brings everything back.

## To describe a file

Choose a file to open it. A picture shows large, with its details beside it, or under it on a phone. Move to the file before or after with the arrows, or with ← and → on the keyboard. Press Esc, or the cross, to go back to the library.

Describe it while you are there.

- **Alt text** says what an image shows, for someone who cannot see it, such as a person using a screen reader. It is read aloud in place of the picture, so write what matters, not "image of". It is used wherever you place the image without alt text of its own. Where you place it you choose whether it is decorative.
- **Caption** and **Credit** are shown with the image, if the place you use it shows them.
- **Title** and **License** keep your own records.

Each field is saved when you leave it, and the page says **Saved.** The details may offer **Suggest alt text**, if the site has the assistant on; read the suggestion and use it only if it is right.

The **File address** is under the type and size. Choose **Copy** to copy it; the button says **Copied** for two seconds.

**Uploaded for** is the item the file was first uploaded for. Use it to show every file uploaded for one item.

## To replace a file

You replace the file but not its place in the library. Every item that uses it follows.

1. Open the file.
2. Choose **Replace…** and pick the new file. It must be of the same kind.

The file keeps its title, description and every use. For an image, its sizes are made again in the background.

## To crop, turn or flip a picture

Open the picture and choose **Edit image**.

- **Crop** puts a frame over the picture. Drag the frame, a corner or a side, or press beside the frame and drag to draw a new one. From the keyboard, Tab goes to the frame and to each corner and side, and the arrow keys move it, further with Shift. Choose a shape, such as 16 : 9, to keep the frame to it, or **Any shape**. Then choose **Use this crop**, or **Cancel**.
- **Rotate** turns it a quarter turn to the right each time.
- **Flip** swaps its left and right.

Choose **Save**. Every place that shows the picture shows the new one; the page says how many there are. The file you uploaded is kept, so **Back to the original**, then **Save**, undoes it all, whenever you like. To change one place only, upload the picture again and crop that copy.

The **Focal point** is what each shape the site makes keeps in view. Click the picture where the subject is. It stays on the subject when you crop, turn or flip.

## To see where a file is used

Open the file. Under **Used in** it lists the items that use it, or says "Not used anywhere." Check this before you delete.

## To move a file to the trash, restore it, or delete it for good

1. Open the file and choose **Move to trash**. If live items use it, Teme tells you what they will show instead. Items that use it show nothing in its place until you restore it.
2. To bring it back, open the **Trash** view, open the file and choose **Restore**. Every item that used it shows it again.
3. To remove it for good, choose **Delete permanently**. This deletes the file and every size made from it, and it can't be undone.

## If an image's sizes failed

The file says "Teme couldn't make this image's sizes." Choose **Try again**. The sizes are made in the background, so a worker must be running. If **Try again** does not help, tell whoever runs the server.

The upload list has its own **Retry**. That is for a file that failed to upload, not for sizes.
