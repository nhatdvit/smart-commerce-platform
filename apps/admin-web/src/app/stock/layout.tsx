import type { ReactNode } from 'react';

import { StockTabs } from '@/components/admin/stock/StockTabs';

/**
 * Everything under `/stock` is one area with four sections.
 *
 * The tab strip lives here rather than in each screen so that it cannot
 * disagree with itself, and so a screen added later gets it for free.
 */
export default function StockLayout({ children }: { readonly children: ReactNode }) {
  return (
    <div className="stock-area">
      <StockTabs />
      {children}
    </div>
  );
}
