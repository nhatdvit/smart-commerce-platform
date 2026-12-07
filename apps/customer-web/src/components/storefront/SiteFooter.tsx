'use client';

import { telHref, type StoreProfile } from '@/lib/store-api';

import { IconMail, IconMapPin, IconPhone } from './icons';

interface FooterCategory {
  readonly id: string;
  readonly name: string;
}

interface SiteFooterProps {
  readonly categories: readonly FooterCategory[];
  /** Null until `GET /store` answers, and for good if it never does. */
  readonly profile: StoreProfile | null;
  readonly onSelectCategory: (categoryId: string) => void;
}

/**
 * The page footer: brand, the shop's own contact details, and the categories.
 *
 * Contact details come from the store profile the owner fills in on the admin
 * "Thông tin cửa hàng" screen, and every line is conditional on being set: a
 * shop with no TikTok shows no TikTok, and a shop that has filled in nothing
 * yet shows the brand and the categories exactly as the footer did before.
 *
 * External links open in a new tab with `rel="noopener noreferrer"` - the
 * shop's own Facebook page is somewhere a customer goes to and comes back
 * from, not a place that should be handed a reference to this window.
 */
export function SiteFooter({ categories, profile, onSelectCategory }: SiteFooterProps) {
  // Null when there is nothing to show, so the section below can read the
  // profile without a second null check TypeScript could not carry over.
  const contact =
    profile !== null &&
    (profile.phone !== null ||
      profile.email !== null ||
      profile.address !== null ||
      profile.socialLinks.length > 0)
      ? profile
      : null;

  return (
    <footer className="site-footer">
      <div className="site-footer-grid">
        <div className="site-footer-brand">
          <strong>Bếp nhà mình</strong>
          <p>
            Món ngon nhà làm - đồ ăn sáng, bánh mì, xôi, bún phở và chả đặc sản, chuẩn bị mỗi ngày.
          </p>
        </div>

        {contact === null ? null : (
          <section className="site-footer-contact" aria-label="Thông tin liên hệ">
            <h3>Liên hệ</h3>
            <ul>
              {contact.phone === null ? null : (
                <li>
                  <IconPhone size={16} />
                  <a href={telHref(contact.phone)}>{contact.phone}</a>
                </li>
              )}
              {contact.email === null ? null : (
                <li>
                  <IconMail size={16} />
                  <a href={`mailto:${contact.email}`}>{contact.email}</a>
                </li>
              )}
              {contact.address === null ? null : (
                <li>
                  <IconMapPin size={16} />
                  <span>
                    {contact.address}
                    {contact.addressNote === null ? null : <small>{contact.addressNote}</small>}
                  </span>
                </li>
              )}
            </ul>

            {contact.socialLinks.length === 0 ? null : (
              <ul className="site-footer-social" aria-label="Mạng xã hội">
                {contact.socialLinks.map((link) => (
                  <li key={link.channel}>
                    <a href={link.href} target="_blank" rel="noopener noreferrer">
                      {link.label}
                    </a>
                  </li>
                ))}
              </ul>
            )}
          </section>
        )}

        {categories.length === 0 ? null : (
          <nav className="site-footer-links" aria-label="Danh mục sản phẩm">
            <h3>Danh mục</h3>
            <ul>
              {categories.map((category) => (
                <li key={category.id}>
                  <button type="button" onClick={() => onSelectCategory(category.id)}>
                    {category.name}
                  </button>
                </li>
              ))}
            </ul>
          </nav>
        )}
      </div>

      <p className="site-footer-bottom">© 2026 Bếp nhà mình</p>
    </footer>
  );
}
