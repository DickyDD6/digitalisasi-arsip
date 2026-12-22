import { ensureCsrfToken } from "./http";

export const getCsrfToken = async (): Promise<string | null> => {
  return ensureCsrfToken();
};
