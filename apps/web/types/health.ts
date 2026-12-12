export interface ApiHealthResponse {
  status: string;
  app: string;
  environment: string;
  timezone: string;
  locale: string;
  timestamp: string;
  database: {
    connection: string;
    connected: boolean;
    error: string | null;
  };
}
