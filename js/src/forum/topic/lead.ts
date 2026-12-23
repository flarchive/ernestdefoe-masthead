/**
 * Facts about the opening post read from what is already on the page: its
 * rendered HTML, which the discussion payload carries anyway. No request.
 *
 * Memoised on the HTML string itself, so a redraw costs a string compare and
 * an edited post is read again.
 */
import app from 'flarum/forum/app';

/** Only an http(s) or same-site address; never one that could leave the attribute. */
const safe = (src: string) => /^(https?:\/\/|\/(?![\/\\]))/i.test(src) && !/[\s"'<>\\]/.test(src);

/** The banner's picture: its address, the full-size one a click opens, and its shape when the HTML says. */
export type Lead = { src: string; full: string; width: number; height: number };

const cache = new Map<any, { html: string; image: Lead | null; minutes: number }>();

/** A link around the picture to an image file (fof/upload's preview links to its original). */
const imageFile = (href: string) => safe(href) && /\.(avif|gif|jpe?g|png|webp)(\?|#|$)/i.test(href);

/** A positive whole number of pixels from an attribute, or 0. */
const px = (value: string | null) => {
  const n = parseInt(value || '', 10);
  return n > 0 && n < 100000 ? n : 0;
};

function read(post: any) {
  const html: string = post?.contentHtml?.() || '';
  const hit = cache.get(post);
  if (hit && hit.html === html) return hit;

  // DOMParser, never a detached <div>: a parsed document runs no scripts and
  // fetches no images while being read.
  const doc = new DOMParser().parseFromString(html, 'text/html');
  const img = doc.querySelector('img[src]') as HTMLImageElement | null;
  const src = img?.getAttribute('src') || '';
  const words = (doc.body.textContent || '').trim().split(/\s+/).filter(Boolean).length;

  const value = {
    html,
    // Only an http(s) or same-site address becomes a banner; a path whose
    // second character is a slash or a backslash is another site to a
    // browser, so it is refused like the server's Images::safe refuses it.
    // A preview (fof/upload's thumbnail) links to its original; the banner
    // keeps the light preview and a click opens the original.
    image: safe(src)
      ? (() => {
          const href = img!.closest('a[href]')?.getAttribute('href') || '';
          return { src, full: imageFile(href) ? href : src, width: px(img!.getAttribute('width')), height: px(img!.getAttribute('height')) };
        })()
      : null,
    // 230 words a minute, never "0 min read".
    minutes: Math.max(1, Math.round(words / 230)),
  };

  cache.set(post, value);
  if (cache.size > 50) cache.delete(cache.keys().next().value);

  return value;
}

export function leadImage(post: any): Lead | null {
  return post ? read(post).image : null;
}

/** The author's Backdrop profile cover, when ernestdefoe/backdrop sent one. */
function cover(post: any): Lead | null {
  const url = post?.user?.()?.attribute?.('backdrop')?.url;

  return typeof url === 'string' && safe(url) ? { src: url, full: url, width: 0, height: 0 } : null;
}

/**
 * The banner at the top of the article, as the Pictures setting asks: the
 * post's own picture falling back to the author's Backdrop cover (the
 * default), either one alone, or none.
 */
export function bannerFor(post: any): Lead | null {
  if (!post) return null;

  switch (app.forum.attribute<string>('mastheadPictures')) {
    case 'off':
      return null;
    case 'image':
      return leadImage(post);
    case 'backdrop':
      return cover(post);
    default:
      return leadImage(post) || cover(post);
  }
}

export function readMinutes(post: any): number | null {
  return post ? read(post).minutes : null;
}
