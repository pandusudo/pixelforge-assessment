export type AdminPage<T> = {
    data: T[];
    from: number | null;
    to: number | null;
    total: number;
    prev_page_url: string | null;
    next_page_url: string | null;
};

export type AdminAccount = {
    id: number;
    name: string;
    email: string;
    registeredAt: string | null;
    verified: boolean;
};
